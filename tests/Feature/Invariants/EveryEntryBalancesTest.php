<?php

declare(strict_types=1);

use App\Models\JournalEntry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Exceptions\UnbalancedEntry;
use RaviStack\Ledger\Journal\JournalEntry as DomainEntry;
use RaviStack\Ledger\Journal\JournalLine;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Ledger\RandomLedger;

/*
| SRS §9 invariant test 1 — every entry balances.
|
| A thousand random entries (base-currency, single foreign currency, and FX
| settlements across currencies) go through the public posting path. Each
| one is then read back from the database and checked: debits equal credits
| in base currency, and in transaction currency when all lines share one.
|
| Replay a failure with LEDGER_SEED=<seed> php artisan test --filter=...
*/

beforeEach(function (): void {
    LedgerFixtures::actAs(LedgerFixtures::tenant());
});

it('posts a thousand random entries that each balance in base and transaction currency', function (): void {
    $random = new RandomLedger(RandomLedger::seed());
    $ids = $random->post(1000);

    $unbalanced = DB::select(<<<'SQL'
        select l.journal_entry_id,
               sum(l.base_debit_minor) as base_debit, sum(l.base_credit_minor) as base_credit,
               count(distinct l.currency) as currencies,
               sum(l.debit_minor) as debit, sum(l.credit_minor) as credit,
               count(*) as lines
          from journal_lines l
          join journal_entries e on e.id = l.journal_entry_id
         where e.status = 'posted'
         group by l.journal_entry_id
        having sum(l.base_debit_minor) <> sum(l.base_credit_minor)
            or (count(distinct l.currency) = 1 and sum(l.debit_minor) <> sum(l.credit_minor))
            or count(*) < 2
        SQL);

    $multiCurrency = DB::scalar(<<<'SQL'
        select count(*) from (
            select journal_entry_id from journal_lines group by journal_entry_id having count(distinct currency) > 1
        ) x
        SQL);

    expect($ids)->toHaveCount(1000)
        ->and(JournalEntry::query()->where('status', 'posted')->count())->toBe(1000)
        ->and($unbalanced)->toBe([], "seed {$random->seed}")
        // The generator really exercised the cross-currency rule.
        ->and($multiCurrency)->toBeGreaterThan(0, "seed {$random->seed}");
})->group('invariants', 'slow');

it('cannot construct an unbalanced entry to post in the first place', function (): void {
    new DomainEntry(new Currency('USD'), new DateTimeImmutable('2026-07-15'), 'Off by one', [
        JournalLine::debit(LedgerFixtures::account('1120'), Money::of(10_000, 'USD')),
        JournalLine::credit(LedgerFixtures::account('4100'), Money::of(9_999, 'USD')),
    ], SourceRef::manual());
})->throws(UnbalancedEntry::class)->group('invariants');

it('is backed by the database: an unbalanced posted entry written with raw SQL is rejected', function (): void {
    $entry = LedgerFixtures::post(10_000);

    // Bypass every PHP check: make a draft, give it unbalanced lines, post it.
    $draftId = DB::table('journal_entries')->insertGetId([
        'tenant_id' => $entry->tenant_id,
        'entry_date' => '2026-07-15',
        'description' => 'raw',
        'source_type' => 'manual',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ([['1120', 10_000, 0], ['4100', 0, 9_999]] as $i => [$code, $debit, $credit]) {
        DB::table('journal_lines')->insert([
            'tenant_id' => $entry->tenant_id,
            'journal_entry_id' => $draftId,
            'account_id' => LedgerFixtures::account($code),
            'line_number' => $i + 1,
            'debit_minor' => $debit,
            'credit_minor' => $credit,
            'base_debit_minor' => $debit,
            'base_credit_minor' => $credit,
            'currency' => 'USD',
        ]);
    }

    DB::table('journal_entries')->where('id', $draftId)->update([
        'status' => 'posted',
        'entry_number' => 999,
        'period_id' => $entry->period_id,
        'posted_at' => now(),
    ]);
})->throws(QueryException::class, 'unbalanced_entry')->group('invariants');

it('is backed by the database: a mixed-currency entry unbalanced only in base currency is rejected', function (): void {
    $entry = LedgerFixtures::post(10_000);

    $draftId = DB::table('journal_entries')->insertGetId([
        'tenant_id' => $entry->tenant_id, 'entry_date' => '2026-07-15', 'description' => 'raw fx',
        'source_type' => 'manual', 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // $100.00 debit against €90.00 credit booked as $99.99: the currencies
    // differ, so only the base-currency rule applies — and it is a cent out.
    DB::table('journal_lines')->insert([
        [
            'tenant_id' => $entry->tenant_id, 'journal_entry_id' => $draftId,
            'account_id' => LedgerFixtures::account('1120'), 'line_number' => 1,
            'debit_minor' => 10_000, 'credit_minor' => 0, 'base_debit_minor' => 10_000, 'base_credit_minor' => 0,
            'currency' => 'USD', 'fx_rate' => '1',
        ],
        [
            'tenant_id' => $entry->tenant_id, 'journal_entry_id' => $draftId,
            'account_id' => LedgerFixtures::account('1200'), 'line_number' => 2,
            'debit_minor' => 0, 'credit_minor' => 9_000, 'base_debit_minor' => 0, 'base_credit_minor' => 9_999,
            'currency' => 'EUR', 'fx_rate' => '1.111',
        ],
    ]);

    DB::table('journal_entries')->where('id', $draftId)->update([
        'status' => 'posted', 'entry_number' => 999, 'period_id' => $entry->period_id, 'posted_at' => now(),
    ]);
})->throws(QueryException::class, 'unbalanced_entry')->group('invariants');

it('is backed by the database: a single-currency entry balanced in base but not in its own currency is rejected', function (): void {
    $entry = LedgerFixtures::post(10_000);

    $draftId = DB::table('journal_entries')->insertGetId([
        'tenant_id' => $entry->tenant_id, 'entry_date' => '2026-07-15', 'description' => 'raw eur',
        'source_type' => 'manual', 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // €100 debit against €101 credit, both booked as $100: base balances,
    // the transaction currency does not.
    DB::table('journal_lines')->insert([
        [
            'tenant_id' => $entry->tenant_id, 'journal_entry_id' => $draftId,
            'account_id' => LedgerFixtures::account('1120'), 'line_number' => 1,
            'debit_minor' => 10_000, 'credit_minor' => 0, 'base_debit_minor' => 10_000, 'base_credit_minor' => 0,
            'currency' => 'EUR', 'fx_rate' => '1',
        ],
        [
            'tenant_id' => $entry->tenant_id, 'journal_entry_id' => $draftId,
            'account_id' => LedgerFixtures::account('1200'), 'line_number' => 2,
            'debit_minor' => 0, 'credit_minor' => 10_100, 'base_debit_minor' => 0, 'base_credit_minor' => 10_000,
            'currency' => 'EUR', 'fx_rate' => '1',
        ],
    ]);

    DB::table('journal_entries')->where('id', $draftId)->update([
        'status' => 'posted', 'entry_number' => 999, 'period_id' => $entry->period_id, 'posted_at' => now(),
    ]);
})->throws(QueryException::class, 'unbalanced_entry')->group('invariants');

it('is backed by the database: a posted entry with a single line is rejected', function (): void {
    $entry = LedgerFixtures::post(10_000);

    $draftId = DB::table('journal_entries')->insertGetId([
        'tenant_id' => $entry->tenant_id, 'entry_date' => '2026-07-15', 'description' => 'raw',
        'source_type' => 'manual', 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('journal_lines')->insert([
        'tenant_id' => $entry->tenant_id, 'journal_entry_id' => $draftId,
        'account_id' => LedgerFixtures::account('1120'), 'line_number' => 1,
        'debit_minor' => 0, 'credit_minor' => 0, 'base_debit_minor' => 0, 'base_credit_minor' => 0, 'currency' => 'USD',
    ]);
})->throws(QueryException::class, 'journal_lines_one_side')->group('invariants');
