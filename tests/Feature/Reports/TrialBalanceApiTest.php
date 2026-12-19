<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\User;
use Tests\Support\Ledger\LedgerFixtures;

/*
| SRS §10 phase 3 gate: "a manual entry posts and appears in a trial
| balance". Driven entirely through the HTTP API, the way the SPA does it.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
});

/**
 * @return array<string, array<string, mixed>> account code → row
 */
function trialBalanceRows(array $rows): array
{
    $byCode = [];
    foreach ($rows as $row) {
        $byCode[$row['account']['code']] = $row;
    }

    return $byCode;
}

it('shows a manual entry once it is posted, and not before (phase 3 gate)', function (): void {
    $as = fn () => $this->actingAsMember($this->owner, $this->tenant);

    $id = $as()->postJson('/api/v1/journal-entries', LedgerFixtures::payload(12_345))
        ->assertCreated()
        ->json('data.id');

    $as()->getJson('/api/v1/reports/trial-balance')
        ->assertOk()
        ->assertJsonPath('data.attributes.rows', [])
        ->assertJsonPath('data.attributes.total_net.amount', 0);

    $as()->postJson("/api/v1/journal-entries/{$id}/post")->assertOk()->assertJsonPath('data.attributes.status', 'posted');

    $report = $as()->getJson('/api/v1/reports/trial-balance')
        ->assertOk()
        ->assertJsonPath('data.type', 'trial-balances')
        ->assertJsonPath('data.attributes.from', null)
        ->assertJsonPath('data.attributes.to', '2026-07-15')
        ->assertJsonPath('data.attributes.total_debit.amount', 12_345)
        ->assertJsonPath('data.attributes.total_credit.amount', 12_345)
        ->assertJsonPath('data.attributes.total_net', ['amount' => 0, 'currency' => 'USD', 'formatted' => '$0.00'])
        ->json('data.attributes');

    $rows = trialBalanceRows($report['rows']);

    expect(array_column(array_column($report['rows'], 'account'), 'code'))->toBe(['1120', '4100'])
        ->and($rows['1120']['debit']['amount'])->toBe(12_345)
        ->and($rows['1120']['net']['amount'])->toBe(12_345)
        ->and($rows['4100']['credit']['amount'])->toBe(12_345)
        ->and($rows['4100']['net']['amount'])->toBe(-12_345)
        ->and($rows['4100']['account']['name'])->toBe('Sales');
});

it('nets a reversed entry to zero on both accounts', function (): void {
    $as = fn () => $this->actingAsMember($this->owner, $this->tenant);
    $entry = LedgerFixtures::post(7_500);

    $as()->postJson("/api/v1/journal-entries/{$entry->id}/reverse")->assertCreated();

    $rows = trialBalanceRows($as()->getJson('/api/v1/reports/trial-balance')->json('data.attributes.rows'));

    expect($rows['1120']['debit']['amount'])->toBe(7_500)
        ->and($rows['1120']['credit']['amount'])->toBe(7_500)
        ->and($rows['1120']['net']['amount'])->toBe(0)
        ->and($rows['4100']['net']['amount'])->toBe(0);
});

it('is cumulative to the end date, or a period\'s movements with a start date', function (): void {
    $as = fn () => $this->actingAsMember($this->owner, $this->tenant);
    LedgerFixtures::post(1_000, '2026-06-10');
    LedgerFixtures::post(2_000, '2026-07-10');

    expect($as()->getJson('/api/v1/reports/trial-balance?to=2026-07-31')->json('data.attributes.total_debit.amount'))->toBe(3_000)
        ->and($as()->getJson('/api/v1/reports/trial-balance?to=2026-06-30')->json('data.attributes.total_debit.amount'))->toBe(1_000)
        ->and($as()->getJson('/api/v1/reports/trial-balance?from=2026-07-01&to=2026-07-31')->json('data.attributes.total_debit.amount'))->toBe(2_000);

    $as()->getJson('/api/v1/reports/trial-balance?from=2026-08-01&to=2026-07-01')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to']);
});

it('exports CSV with a totals row', function (): void {
    LedgerFixtures::post(12_345);

    $csv = $this->actingAsMember($this->owner, $this->tenant)->get('/api/v1/reports/trial-balance?export=csv')
        ->assertOk()
        ->streamedContent();

    expect(explode("\n", trim($csv)))->toBe([
        'code,name,type,debit,credit,net',
        '1120,"Bank — operating account",asset,123.45,0.00,123.45',
        '4100,Sales,income,0.00,123.45,-123.45',
        ',Total,,123.45,123.45,0.00',
    ]);
});

it('is readable by a viewer', function (): void {
    $viewer = LedgerFixtures::member($this->tenant, TenantRole::Viewer);

    $this->actingAsMember($viewer, $this->tenant)->getJson('/api/v1/reports/trial-balance')->assertOk();
});
