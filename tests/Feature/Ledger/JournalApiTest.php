<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\TestCase;

/*
| FR-2 journal endpoints (SRS §7): draft → post → reverse, filters,
| validation, roles, and the Money serialisation shape.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
});

function asOwner(): TestCase
{
    return test()->actingAsMember(test()->owner, test()->tenant);
}

describe('drafts', function (): void {
    it('creates a draft that does not touch balances', function (): void {
        $response = asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload(12_345))
            ->assertCreated()
            ->assertJsonPath('data.type', 'journal-entries')
            ->assertJsonPath('data.attributes.status', 'draft')
            ->assertJsonPath('data.attributes.entry_number', null)
            ->assertJsonPath('data.attributes.source.label', 'manual')
            ->assertJsonPath('data.attributes.lines.0.debit', ['amount' => 12_345, 'currency' => 'USD', 'formatted' => '$123.45'])
            ->assertJsonPath('data.attributes.lines.1.credit.amount', 12_345)
            ->assertJsonPath('data.attributes.total_debit.amount', 12_345);

        expect($response->json('data.attributes.lines.0.account.code'))->toBe('1120')
            ->and(DB::table('account_period_balances')->count())->toBe(0);
    });

    it('refuses an unbalanced draft with a stable code', function (): void {
        $payload = LedgerFixtures::payload();
        $payload['lines'][1]['credit'] = 9_999;

        asOwner()->postJson('/api/v1/journal-entries', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'unbalanced_entry');

        expect(JournalEntry::query()->count())->toBe(0);
    });

    it('requires exactly one of debit or credit on each line', function (array $line): void {
        $payload = LedgerFixtures::payload();
        $payload['lines'][0] = ['account_id' => LedgerFixtures::account('1120'), ...$line];

        asOwner()->postJson('/api/v1/journal-entries', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0']);
    })->with([
        'both' => [['debit' => 100, 'credit' => 100]],
        'neither' => [['debit' => 0, 'credit' => 0]],
        'missing' => [[]],
    ]);

    it('validates the payload shape', function (): void {
        asOwner()->postJson('/api/v1/journal-entries', [
            'entry_date' => '15/07/2026',
            'lines' => [['account_id' => 999_999, 'debit' => -5, 'currency' => 'usd', 'fx_rate' => '1e3']],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'entry_date', 'description', 'lines',
            'lines.0.account_id', 'lines.0.debit', 'lines.0.currency', 'lines.0.fx_rate',
        ]);
    });

    it('rejects an account of another tenant as if it did not exist', function (): void {
        $otherTenant = LedgerFixtures::tenant();
        $foreignAccount = app(TenantContext::class)->runAs($otherTenant, fn () => LedgerFixtures::account('1120'));

        $payload = LedgerFixtures::payload();
        $payload['lines'][0]['account_id'] = $foreignAccount;

        asOwner()->postJson('/api/v1/journal-entries', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.account_id']);
    });

    it('updates a draft, replacing its lines', function (): void {
        $id = asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload(1_000))->json('data.id');

        $payload = LedgerFixtures::payload(2_000, debit: '5200', credit: '1110');
        $payload['description'] = 'Corrected';

        asOwner()->patchJson("/api/v1/journal-entries/{$id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.attributes.description', 'Corrected')
            ->assertJsonPath('data.attributes.lines.0.account.code', '5200')
            ->assertJsonPath('data.attributes.lines.0.debit.amount', 2_000)
            ->assertJsonCount(2, 'data.attributes.lines');
    });

    it('deletes a draft', function (): void {
        $id = asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->json('data.id');

        asOwner()->deleteJson("/api/v1/journal-entries/{$id}")->assertNoContent();

        expect(JournalEntry::query()->count())->toBe(0)
            ->and(DB::table('journal_lines')->count())->toBe(0);
    });

    it('accepts foreign-currency lines with a rate', function (): void {
        $payload = [
            'entry_date' => '2026-07-15',
            'description' => 'EUR invoice settled',
            'lines' => [
                ['account_id' => LedgerFixtures::account('1120'), 'debit' => 10_850],
                ['account_id' => LedgerFixtures::account('1200'), 'credit' => 10_000, 'currency' => 'EUR', 'fx_rate' => '1.085'],
            ],
        ];

        asOwner()->postJson('/api/v1/journal-entries', $payload)
            ->assertCreated()
            ->assertJsonPath('data.attributes.lines.1.credit', ['amount' => 10_000, 'currency' => 'EUR', 'formatted' => '€100.00'])
            ->assertJsonPath('data.attributes.lines.1.base_credit.amount', 10_850)
            ->assertJsonPath('data.attributes.lines.1.fx_rate', '1.08500000');
    });
});

describe('posting and reversing', function (): void {
    it('posts a draft: number, period, timestamp, balances', function (): void {
        $id = asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload(5_000))->json('data.id');

        asOwner()->postJson("/api/v1/journal-entries/{$id}/post")
            ->assertOk()
            ->assertJsonPath('data.attributes.status', 'posted')
            ->assertJsonPath('data.attributes.entry_number', 1)
            ->assertJsonPath('data.attributes.posted_at', '2026-07-15T10:00:00+00:00');

        $bank = Account::query()->where('code', '1120')->firstOrFail();
        expect($bank->balanceAsOf(new DateTimeImmutable('2026-07-31'))->amount)->toBe(5_000);
    });

    it('numbers posted entries without gaps, even when a posting fails', function (): void {
        $first = asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->json('data.id');
        $bad = asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload(date: '2027-02-01'))->json('data.id');
        $second = asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->json('data.id');

        asOwner()->postJson("/api/v1/journal-entries/{$first}/post")->assertJsonPath('data.attributes.entry_number', 1);
        asOwner()->postJson("/api/v1/journal-entries/{$bad}/post")->assertJsonPath('code', 'no_period_for_date');
        asOwner()->postJson("/api/v1/journal-entries/{$second}/post")->assertJsonPath('data.attributes.entry_number', 2);
    });

    it('reverses a posted entry into today\'s period by default, linking both ways', function (): void {
        $original = LedgerFixtures::post(7_500, '2026-03-10');

        $reversal = asOwner()->postJson("/api/v1/journal-entries/{$original->id}/reverse")
            ->assertCreated()
            ->assertJsonPath('data.attributes.status', 'posted')
            ->assertJsonPath('data.attributes.entry_date', '2026-07-15')
            ->assertJsonPath('data.attributes.reverses_entry_id', $original->id)
            ->assertJsonPath('data.attributes.lines.0.credit.amount', 7_500)
            ->json('data.id');

        asOwner()->getJson("/api/v1/journal-entries/{$original->id}")
            ->assertJsonPath('data.attributes.reversed_by_entry_id', (int) $reversal);

        $bank = Account::query()->where('code', '1120')->firstOrFail();
        expect($bank->balanceAsOf(new DateTimeImmutable('2026-12-31'))->amount)->toBe(0);
    });

    it('reverses on a chosen date with a chosen description', function (): void {
        $original = LedgerFixtures::post(7_500, '2026-03-10');

        asOwner()->postJson("/api/v1/journal-entries/{$original->id}/reverse", ['date' => '2026-04-01', 'description' => 'Wrong account'])
            ->assertCreated()
            ->assertJsonPath('data.attributes.entry_date', '2026-04-01')
            ->assertJsonPath('data.attributes.description', 'Wrong account');
    });

    it('refuses to reverse twice', function (): void {
        $original = LedgerFixtures::post();
        asOwner()->postJson("/api/v1/journal-entries/{$original->id}/reverse")->assertCreated();

        asOwner()->postJson("/api/v1/journal-entries/{$original->id}/reverse")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'entry_already_reversed');
    });

    it('refuses to reverse a draft', function (): void {
        $id = asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->json('data.id');

        asOwner()->postJson("/api/v1/journal-entries/{$id}/reverse")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'entry_not_posted');
    });

    it('refuses to post to a parent account', function (): void {
        $id = asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload(debit: '1100'))->json('data.id');

        asOwner()->postJson("/api/v1/journal-entries/{$id}/post")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account_not_postable');
    });
});

describe('listing', function (): void {
    it('paginates, filters and sorts without N+1 queries', function (): void {
        foreach (['2026-02-10', '2026-05-10', '2026-07-10'] as $date) {
            LedgerFixtures::post(1_000, $date);
        }
        LedgerFixtures::post(1_000, '2026-06-10', debit: '5200', credit: '1110');

        // Strict mode would throw on a lazy load; this asserts eager loading.
        asOwner()->getJson('/api/v1/journal-entries?per_page=2&sort=entry_date')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.attributes.entry_date', '2026-02-10')
            ->assertJsonPath('meta.total', 4);

        asOwner()->getJson('/api/v1/journal-entries?from=2026-05-01&to=2026-06-30')
            ->assertJsonCount(2, 'data');

        asOwner()->getJson('/api/v1/journal-entries?account='.LedgerFixtures::account('5200'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attributes.entry_date', '2026-06-10');
    });

    it('searches description and reference', function (): void {
        asOwner()->postJson('/api/v1/journal-entries', LedgerFixtures::payload());

        asOwner()->getJson('/api/v1/journal-entries?q=RENT-07')->assertJsonCount(1, 'data');
        asOwner()->getJson('/api/v1/journal-entries?q=nothing-like-this')->assertJsonCount(0, 'data');
    });

    it('caps per_page at 200', function (): void {
        asOwner()->getJson('/api/v1/journal-entries?per_page=201')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    });
});

describe('roles (FR-8.4)', function (): void {
    it('lets a viewer read but not write', function (): void {
        $viewer = LedgerFixtures::member($this->tenant, TenantRole::Viewer);
        $entry = LedgerFixtures::post();

        $as = fn () => $this->actingAsMember($viewer, $this->tenant);

        $as()->getJson('/api/v1/journal-entries')->assertOk();
        $as()->getJson("/api/v1/journal-entries/{$entry->id}")->assertOk();
        $as()->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->assertForbidden();
        $as()->postJson("/api/v1/journal-entries/{$entry->id}/reverse")->assertForbidden();
    });

    it('lets an accountant post and reverse', function (): void {
        $accountant = LedgerFixtures::member($this->tenant, TenantRole::Accountant);

        $id = $this->actingAsMember($accountant, $this->tenant)
            ->postJson('/api/v1/journal-entries', LedgerFixtures::payload())
            ->assertCreated()
            ->json('data.id');

        $this->postJson("/api/v1/journal-entries/{$id}/post")->assertOk();
        $this->postJson("/api/v1/journal-entries/{$id}/reverse")->assertCreated();
    });
});
