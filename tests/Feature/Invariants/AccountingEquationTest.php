<?php

declare(strict_types=1);

use App\Models\Account;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Ledger\RandomLedger;

/*
| SRS §9 invariant test 3 — the accounting equation holds:
|
|     assets = liabilities + equity + income − expenses
|
| at every month end of the seeded year. Balances are taken with each type's
| normal sign (Account::normalBalanceAsOf), so this also checks that the sign
| conventions for the five account types are right. The same check on the
| full demo seeder is in DemoSeederTest.
*/

beforeEach(function (): void {
    LedgerFixtures::actAs(LedgerFixtures::tenant());
});

it('holds at every month end of a year of random postings', function (): void {
    $random = new RandomLedger(RandomLedger::seed());
    $random->post(300);

    /** @var Collection<int, Account> $accounts */
    $accounts = Account::query()->get();

    for ($month = 1; $month <= 12; $month++) {
        $monthEnd = (new DateTimeImmutable(sprintf('2026-%02d-01', $month)))->modify('last day of this month');

        $byType = array_fill_keys(array_map(fn (AccountType $t) => $t->value, AccountType::cases()), 0);
        foreach ($accounts as $account) {
            $byType[$account->type->value] += $account->normalBalanceAsOf($monthEnd)->amount;
        }

        $assets = $byType['asset'];
        $rightSide = $byType['liability'] + $byType['equity'] + $byType['income'] - $byType['expense'];

        expect($assets)->toBe($rightSide, "seed {$random->seed}, month end {$monthEnd->format('Y-m-d')}");
    }

    // Guard against a vacuous pass: the year has real activity on both sides.
    expect(DB::table('journal_lines')->sum('base_debit_minor'))->toBeGreaterThan(0);
})->group('invariants', 'slow');

it('signs balances by account type', function (): void {
    // Owner puts 1,000 into the bank (asset up, equity up), spends 300 on rent
    // (expense up, asset down), invoices 500 of sales on credit.
    LedgerFixtures::post(100_000, '2026-07-01', debit: '1120', credit: '3100');
    LedgerFixtures::post(30_000, '2026-07-02', debit: '5200', credit: '1120');
    LedgerFixtures::post(50_000, '2026-07-03', debit: '1200', credit: '4100');

    $balance = fn (string $code): int => Account::query()->where('code', $code)->firstOrFail()
        ->normalBalanceAsOf(new DateTimeImmutable('2026-07-31'))->amount;

    expect($balance('1120'))->toBe(70_000)      // bank, debit-normal
        ->and($balance('1200'))->toBe(50_000)   // receivables
        ->and($balance('3100'))->toBe(100_000)  // capital, credit-normal, shown positive
        ->and($balance('4100'))->toBe(50_000)   // sales
        ->and($balance('5200'))->toBe(30_000);  // rent

    // Raw balanceAsOf is debit-positive: a credit-normal account reads negative.
    expect(Account::query()->where('code', '3100')->firstOrFail()
        ->balanceAsOf(new DateTimeImmutable('2026-07-31'))->amount)->toBe(-100_000);
})->group('invariants');
