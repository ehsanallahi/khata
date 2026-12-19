<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\User;
use Tests\Support\Ledger\LedgerFixtures;

/*
| FR-1 chart of accounts over HTTP (SRS §7 /accounts): the tree with derived
| balances, CRUD and its domain rules, roles, CSV export, and the account
| ledger with a running balance.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
});

/**
 * @return array<string, mixed>
 */
function flatAccount(array $flat, string $code): array
{
    foreach ($flat as $resource) {
        if ($resource['attributes']['code'] === $code) {
            return $resource['attributes'];
        }
    }

    throw new RuntimeException("Account {$code} not in the response.");
}

describe('the chart', function (): void {
    it('returns a tree whose balances roll up to the parents', function (): void {
        LedgerFixtures::post(10_000, '2026-07-15', '1120', '4100');

        $response = $this->actingAsMember($this->owner, $this->tenant)->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertJsonPath('meta.as_of', '2026-07-15')
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.type', 'accounts')
            ->assertJsonPath('data.0.attributes.code', '1000')
            ->assertJsonPath('data.0.attributes.balance.amount', 10_000)
            ->assertJsonPath('data.0.attributes.postable', false)
            ->assertJsonPath('data.0.attributes.children.0.attributes.code', '1100')
            ->assertJsonPath('data.0.attributes.children.0.attributes.children.1.attributes.code', '1120')
            ->assertJsonPath('data.0.attributes.children.0.attributes.children.1.attributes.balance.formatted', '$100.00');

        // Income is credit-normal: a credit balance reads positive.
        expect($response->json('data.3.attributes.code'))->toBe('4000')
            ->and($response->json('data.3.attributes.balance.amount'))->toBe(10_000);
    });

    it('computes balances as of the requested date', function (): void {
        LedgerFixtures::post(10_000, '2026-07-15');

        $this->actingAsMember($this->owner, $this->tenant)->getJson('/api/v1/accounts?as_of=2026-07-14')
            ->assertOk()
            ->assertJsonPath('data.0.attributes.balance.amount', 0);
    });

    it('returns a flat list in tree order', function (): void {
        $flat = $this->actingAsMember($this->owner, $this->tenant)->getJson('/api/v1/accounts?format=flat')
            ->assertOk()
            ->assertJsonCount(37, 'data')
            ->json('data');

        expect(array_column(array_column(array_slice($flat, 0, 3), 'attributes'), 'code'))->toBe(['1000', '1100', '1110'])
            ->and($flat[0]['attributes'])->not->toHaveKey('children')
            ->and(flatAccount($flat, '1110'))->toMatchArray(['postable' => true, 'depth' => 2, 'is_system' => false])
            ->and(flatAccount($flat, '1200')['is_system'])->toBeTrue();
    });

    it('exports the chart as CSV', function (): void {
        LedgerFixtures::post(12_345, '2026-07-15', '1120', '4100');

        $response = $this->actingAsMember($this->owner, $this->tenant)->get('/api/v1/accounts?export=csv')->assertOk();
        $csv = $response->streamedContent();

        expect($response->headers->get('Content-Type'))->toStartWith('text/csv')
            ->and($csv)->toStartWith("code,name,type,subtype,parent_code,currency,postable,archived,balance\n")
            ->and($csv)->toContain("1120,\"Bank — operating account\",asset,bank,1100,,yes,no,123.45\n")
            ->and($csv)->toContain("4100,Sales,income,,4000,,yes,no,123.45\n");
    });
});

describe('creating accounts', function (): void {
    it('adds an account under a parent of the same type', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/accounts', [
            'code' => '1130',
            'name' => 'Petty cash',
            'type' => 'asset',
            'parent_id' => LedgerFixtures::account('1100'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.attributes.code', '1130')
            ->assertJsonPath('data.attributes.postable', true)
            ->assertJsonPath('data.attributes.depth', 2)
            ->assertJsonPath('data.attributes.balance.amount', 0);

        expect(AuditLog::query()->where('auditable_type', 'accounts')->where('event', 'created')->latest('id')->value('after'))
            ->toMatchArray(['code' => '1130', 'name' => 'Petty cash']);
    });

    it('refuses a parent with posted lines (FR-1.3)', function (): void {
        LedgerFixtures::post(10_000, '2026-07-15', '1120', '4100');

        $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/accounts', [
            'code' => '1121', 'name' => 'Sub-bank', 'type' => 'asset', 'parent_id' => LedgerFixtures::account('1120'),
        ])->assertUnprocessable()->assertJsonPath('code', 'account_has_postings');
    });

    it('refuses a parent of another type or an archived parent', function (string $parentCode, ?array $archive): void {
        $parentId = LedgerFixtures::account($parentCode);
        if ($archive !== null) {
            Account::query()->whereKey($parentId)->update($archive);
        }

        $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/accounts', [
            'code' => '9999', 'name' => 'Misfit', 'type' => 'asset', 'parent_id' => $parentId,
        ])->assertUnprocessable()->assertJsonPath('code', 'invalid_account_parent');
    })->with([
        'liability parent' => ['2100', null],
        'archived parent' => ['1400', ['is_archived' => true]],
    ]);

    it('stops a childless account accepting postings once it has a child', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/accounts', [
            'code' => '1410', 'name' => 'Prepaid rent', 'type' => 'asset', 'parent_id' => LedgerFixtures::account('1400'),
        ])->assertCreated();

        $flat = $this->actingAsMember($this->owner, $this->tenant)->getJson('/api/v1/accounts?format=flat')->json('data');
        expect(flatAccount($flat, '1400'))->toMatchArray(['postable' => false, 'has_children' => true]);

        $payload = LedgerFixtures::payload(debit: '1400');
        $id = $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/journal-entries', $payload)->json('data.id');

        $this->actingAsMember($this->owner, $this->tenant)->postJson("/api/v1/journal-entries/{$id}/post")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account_not_postable');
    });

    it('validates code uniqueness and the one-per-tenant system subtypes', function (array $body, string $field): void {
        $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/accounts', [
            'code' => '1999', 'name' => 'New', 'type' => 'asset', ...$body,
        ])->assertUnprocessable()->assertJsonValidationErrors([$field]);
    })->with([
        'duplicate code' => [['code' => '1120'], 'code'],
        'second receivables account' => [['subtype' => 'accounts_receivable'], 'subtype'],
        'unknown type' => [['type' => 'revenue'], 'type'],
        'lowercase currency' => [['currency' => 'usd'], 'currency'],
    ]);
});

describe('changing accounts', function (): void {
    it('renames and recodes', function (): void {
        $id = LedgerFixtures::account('5800');

        $this->actingAsMember($this->owner, $this->tenant)->patchJson("/api/v1/accounts/{$id}", ['name' => 'Travel and meals', 'code' => '5810'])
            ->assertOk()
            ->assertJsonPath('data.attributes.name', 'Travel and meals')
            ->assertJsonPath('data.attributes.code', '5810');
    });

    it('refuses to move an account under itself or its descendants', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)->patchJson('/api/v1/accounts/'.LedgerFixtures::account('1100'), [
            'parent_id' => LedgerFixtures::account('1110'),
        ])->assertUnprocessable()->assertJsonPath('code', 'invalid_account_parent');
    });

    it('re-parents within the same type', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)->patchJson('/api/v1/accounts/'.LedgerFixtures::account('1400'), [
            'parent_id' => LedgerFixtures::account('1500'),
        ])->assertOk()->assertJsonPath('data.attributes.parent_id', LedgerFixtures::account('1500'));
    });

    it('refuses a type or currency change once the account has posted lines (FR-1.4)', function (array $change): void {
        LedgerFixtures::post(10_000, '2026-07-15', '1120', '4100');

        $this->actingAsMember($this->owner, $this->tenant)->patchJson('/api/v1/accounts/'.LedgerFixtures::account('1120'), $change)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account_has_postings');
    })->with([
        'type' => [['type' => 'expense']],
        'currency' => [['currency' => 'EUR']],
    ]);

    it('refuses a type change on a parent', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)->patchJson('/api/v1/accounts/'.LedgerFixtures::account('1100'), ['type' => 'liability'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account_has_children');
    });

    it('changes the type of an unused top-level account', function (): void {
        $id = $this->actingAsMember($this->owner, $this->tenant)
            ->postJson('/api/v1/accounts', ['code' => '6000', 'name' => 'Suspense', 'type' => 'asset'])
            ->json('data.id');

        $this->actingAsMember($this->owner, $this->tenant)->patchJson("/api/v1/accounts/{$id}", ['type' => 'liability'])
            ->assertOk()
            ->assertJsonPath('data.attributes.type', 'liability');
    });

    it('archives and restores a leaf, logging each', function (): void {
        $id = LedgerFixtures::account('5800');

        $this->actingAsMember($this->owner, $this->tenant)->patchJson("/api/v1/accounts/{$id}", ['is_archived' => true])
            ->assertOk()->assertJsonPath('data.attributes.is_archived', true);
        $this->actingAsMember($this->owner, $this->tenant)->patchJson("/api/v1/accounts/{$id}", ['is_archived' => false])
            ->assertOk()->assertJsonPath('data.attributes.is_archived', false);

        expect(AuditLog::query()->where('auditable_type', 'accounts')->where('auditable_id', $id)->orderBy('id')->pluck('event')->map->value->all())
            ->toBe(['created', 'archived', 'restored']);
    });

    it('refuses to archive a parent with active children', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)->patchJson('/api/v1/accounts/'.LedgerFixtures::account('1500'), ['is_archived' => true])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account_has_active_children');
    });

    it('protects system accounts', function (string $method, array $body): void {
        $this->actingAsMember($this->owner, $this->tenant)->json($method, '/api/v1/accounts/'.LedgerFixtures::account('1200'), $body)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'system_account_protected');
    })->with([
        'archive' => ['PATCH', ['is_archived' => true]],
        'retype' => ['PATCH', ['type' => 'expense']],
        'clear subtype' => ['PATCH', ['subtype' => null]],
        'delete' => ['DELETE', []],
    ]);

    it('lets a system account be renamed', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)->patchJson('/api/v1/accounts/'.LedgerFixtures::account('1200'), ['name' => 'Trade debtors'])
            ->assertOk();
    });

    it('writes nothing when nothing changes', function (): void {
        $id = LedgerFixtures::account('5800');
        $before = AuditLog::query()->count();

        $this->actingAsMember($this->owner, $this->tenant)->patchJson("/api/v1/accounts/{$id}", ['name' => 'Travel'])->assertOk();

        expect(AuditLog::query()->count())->toBe($before);
    });
});

describe('deleting accounts', function (): void {
    it('deletes an account nothing refers to', function (): void {
        $id = LedgerFixtures::account('5800');

        $this->actingAsMember($this->owner, $this->tenant)->deleteJson("/api/v1/accounts/{$id}")->assertNoContent();

        expect(Account::query()->whereKey($id)->exists())->toBeFalse()
            ->and(AuditLog::query()->where('auditable_id', $id)->where('event', 'deleted')->exists())->toBeTrue();
    });

    it('refuses an account named by a draft line (archive instead)', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)
            ->postJson('/api/v1/journal-entries', LedgerFixtures::payload(debit: '5200', credit: '1110'))
            ->assertCreated();

        $this->actingAsMember($this->owner, $this->tenant)->deleteJson('/api/v1/accounts/'.LedgerFixtures::account('5200'))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account_in_use');
    });

    it('refuses a parent', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)->deleteJson('/api/v1/accounts/'.LedgerFixtures::account('1500'))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account_has_children');
    });
});

it('lets a viewer read the chart but not change it', function (): void {
    $viewer = LedgerFixtures::member($this->tenant, TenantRole::Viewer);
    $id = LedgerFixtures::account('5800');

    $this->actingAsMember($viewer, $this->tenant)->getJson('/api/v1/accounts')->assertOk();
    $this->actingAsMember($viewer, $this->tenant)->get('/api/v1/accounts?export=csv')->assertOk();
    $this->actingAsMember($viewer, $this->tenant)->getJson("/api/v1/accounts/{$id}/ledger")->assertOk();
    $this->actingAsMember($viewer, $this->tenant)->postJson('/api/v1/accounts', ['code' => '6000', 'name' => 'X', 'type' => 'asset'])->assertForbidden();
    $this->actingAsMember($viewer, $this->tenant)->patchJson("/api/v1/accounts/{$id}", ['name' => 'X'])->assertForbidden();
    $this->actingAsMember($viewer, $this->tenant)->deleteJson("/api/v1/accounts/{$id}")->assertForbidden();
});

it('lets an accountant maintain the chart', function (): void {
    $accountant = LedgerFixtures::member($this->tenant, TenantRole::Accountant);

    $this->actingAsMember($accountant, $this->tenant)
        ->postJson('/api/v1/accounts', ['code' => '6000', 'name' => 'Suspense', 'type' => 'asset'])
        ->assertCreated();
});

describe('the account ledger', function (): void {
    beforeEach(function (): void {
        LedgerFixtures::post(5_000, '2026-06-20', '1120', '4100');
        LedgerFixtures::post(10_000, '2026-07-01', '1120', '4100');
        LedgerFixtures::post(3_000, '2026-07-10', '5200', '1120');
        LedgerFixtures::post(2_000, '2026-07-12', '1120', '4200');
        LedgerFixtures::post(9_999, '2026-08-01', '1120', '4100');
        $this->bank = LedgerFixtures::account('1120');
    });

    it('lists posted lines in a range with an opening and running balance', function (): void {
        $response = $this->actingAsMember($this->owner, $this->tenant)
            ->getJson("/api/v1/accounts/{$this->bank}/ledger?from=2026-07-01&to=2026-07-31")
            ->assertOk()
            ->assertJsonPath('meta.account.code', '1120')
            ->assertJsonPath('meta.opening_balance.amount', 5_000)
            ->assertJsonPath('meta.closing_balance.amount', 14_000)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.type', 'ledger-lines');

        expect(array_map(fn (array $row): array => [
            $row['attributes']['entry_date'],
            $row['attributes']['debit']['amount'],
            $row['attributes']['credit']['amount'],
            $row['attributes']['balance']['amount'],
        ], $response->json('data')))->toBe([
            ['2026-07-01', 10_000, 0, 15_000],
            ['2026-07-10', 0, 3_000, 12_000],
            ['2026-07-12', 2_000, 0, 14_000],
        ]);
    });

    it('carries the running balance across pages', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)
            ->getJson("/api/v1/accounts/{$this->bank}/ledger?from=2026-07-01&to=2026-07-31&per_page=2&page=2")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attributes.balance.amount', 14_000);
    });

    it('signs a credit-normal account positive when in credit', function (): void {
        $this->actingAsMember($this->owner, $this->tenant)
            ->getJson('/api/v1/accounts/'.LedgerFixtures::account('4100').'/ledger')
            ->assertOk()
            ->assertJsonPath('meta.opening_balance.amount', 0)
            ->assertJsonPath('data.0.attributes.balance.amount', 5_000)
            ->assertJsonPath('data.2.attributes.balance.amount', 24_999)
            ->assertJsonPath('meta.closing_balance.amount', 24_999);
    });
});
