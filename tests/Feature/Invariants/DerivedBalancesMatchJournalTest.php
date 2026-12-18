<?php

declare(strict_types=1);

use App\Ledger\BalanceRebuilder;
use App\Models\Account;
use App\Models\Period;
use Illuminate\Support\Facades\DB;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Ledger\RandomLedger;

/*
| SRS §9 invariant test 4 — derived balances match the journal.
|
| For every account and period, account_period_balances.closing equals the
| sum of posted lines up to that period's end. This is the test that catches
| a stale cache. Entries are posted in random date order, so back-dated
| postings (which must roll forward into later periods) are exercised.
*/

beforeEach(function (): void {
    LedgerFixtures::actAs(LedgerFixtures::tenant());
});

it('matches the journal for every account and period after random, out-of-order postings and reversals', function (): void {
    $random = new RandomLedger(RandomLedger::seed());
    $ids = $random->post(300);
    $random->reverseSome($ids, 40, '2026-10-10');
    $random->post(50, '2026-01-01', '2026-03-31');   // back-dated after later periods exist

    $periods = Period::query()->orderBy('starts_on')->get();
    $accounts = Account::query()->pluck('id');
    $checked = 0;

    foreach ($accounts as $accountId) {
        foreach ($periods as $period) {
            $fromJournal = (int) DB::table('journal_lines as l')
                ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->where('l.account_id', $accountId)
                ->where('e.status', 'posted')
                ->where('e.entry_date', '<=', $period->ends_on->format('Y-m-d'))
                ->sum(DB::raw('l.base_debit_minor - l.base_credit_minor'));

            // The cached closing for this period is the latest row at or before it.
            $cached = (int) (DB::table('account_period_balances as b')
                ->join('periods as p', 'p.id', '=', 'b.period_id')
                ->where('b.account_id', $accountId)
                ->where('p.starts_on', '<=', $period->starts_on->format('Y-m-d'))
                ->orderByDesc('p.starts_on')
                ->value('b.closing_minor') ?? 0);

            expect($cached)->toBe($fromJournal, "seed {$random->seed}, account {$accountId}, period {$period->starts_on->format('Y-m')}");
            $checked++;
        }
    }

    expect($checked)->toBe($accounts->count() * 12)
        ->and(app(BalanceRebuilder::class)->drift())->toBe([], "seed {$random->seed}");
})->group('invariants', 'slow');

it('detects drift when the cache is tampered with, and the rebuild restores it', function (): void {
    LedgerFixtures::post(25_000, '2026-03-10');
    LedgerFixtures::post(10_000, '2026-05-10');

    DB::table('account_period_balances')->limit(1)->update([
        'debit_minor' => DB::raw('debit_minor + 1'),
        'closing_minor' => DB::raw('closing_minor + 1'),
    ]);

    $this->artisan('ledger:balances')->assertExitCode(1);

    $this->artisan('ledger:balances --rebuild')->assertExitCode(0);
    $this->artisan('ledger:balances')->assertExitCode(0);
})->group('invariants');

it('detects a missing cache row', function (): void {
    LedgerFixtures::post(25_000, '2026-03-10');

    DB::table('account_period_balances')->limit(1)->delete();

    expect(app(BalanceRebuilder::class)->drift())->toHaveCount(1);
})->group('invariants');
