<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Support\Ledger\LedgerFixtures;

/*
| FR-2.4: the journal list filters by amount and free text, and exports to
| CSV with the same filters.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
});

it('filters by the entry total in minor units', function (): void {
    LedgerFixtures::post(1_000);
    LedgerFixtures::post(5_000);
    LedgerFixtures::post(9_000);

    $amounts = $this->actingAsMember($this->owner, $this->tenant)
        ->getJson('/api/v1/journal-entries?amount_min=2000&amount_max=9000&sort=entry_number')
        ->assertOk()
        ->json('data.*.attributes.total_debit.amount');

    expect($amounts)->toBe([5_000, 9_000]);
});

it('matches free text against line memos and entry numbers', function (): void {
    $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->assertCreated();
    LedgerFixtures::post();
    LedgerFixtures::post();

    $this->actingAsMember($this->owner, $this->tenant)->getJson('/api/v1/journal-entries?q=DEBIT%20SIDE')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.attributes.status', 'draft');

    $this->actingAsMember($this->owner, $this->tenant)->getJson('/api/v1/journal-entries?q=2')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.attributes.entry_number', 2);
});

it('exports one CSV row per line, escaping cells a spreadsheet would run', function (): void {
    $payload = LedgerFixtures::payload(12_345);
    $payload['description'] = '=HYPERLINK("http://evil.test","click")';
    $id = $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/journal-entries', $payload)->json('data.id');
    $this->actingAsMember($this->owner, $this->tenant)->postJson("/api/v1/journal-entries/{$id}/post")->assertOk();

    $lines = explode("\n", trim($this->actingAsMember($this->owner, $this->tenant)->get('/api/v1/journal-entries?export=csv')->assertOk()->streamedContent()));

    expect($lines)->toHaveCount(3)
        ->and($lines[0])->toBe('entry_number,entry_date,status,description,reference,source,account_code,account_name,debit,credit,memo')
        ->and($lines[1])->toBe('1,2026-07-15,posted,"\'=HYPERLINK(""http://evil.test"",""click"")",RENT-07,manual,1120,"Bank — operating account",123.45,0.00,"debit side"')
        ->and($lines[2])->toContain(',4100,Sales,0.00,123.45,');
});

it('applies the list filters to the export', function (): void {
    LedgerFixtures::post(1_000, '2026-06-10');
    LedgerFixtures::post(2_000, '2026-07-10');

    $csv = $this->actingAsMember($this->owner, $this->tenant)->get('/api/v1/journal-entries?export=csv&from=2026-07-01')->streamedContent();

    expect(substr_count(trim($csv), "\n"))->toBe(2)
        ->and($csv)->toContain('2026-07-10')
        ->and($csv)->not->toContain('2026-06-10');
});
