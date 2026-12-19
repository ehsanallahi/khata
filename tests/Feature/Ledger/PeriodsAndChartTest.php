<?php

declare(strict_types=1);

use App\Actions\Periods\OpenFiscalYear;
use App\Actions\Periods\TransitionPeriod;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Models\Period;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;
use RaviStack\Ledger\Exceptions\InvalidPeriodTransition;
use RaviStack\Ledger\Period\PeriodStatus;
use Tests\Support\Ledger\LedgerFixtures;

describe('a new tenant (FR-1.1)', function (): void {
    beforeEach(function (): void {
        LedgerFixtures::actAs(LedgerFixtures::tenant(fiscalStartMonth: 7));
    });

    it('gets the default chart in standard code ranges', function (): void {
        $ranges = [
            AccountType::Asset->value => '1', AccountType::Liability->value => '2', AccountType::Equity->value => '3',
            AccountType::Income->value => '4', AccountType::Expense->value => '5',
        ];

        $accounts = Account::query()->get();

        expect($accounts)->toHaveCount(38);
        foreach ($accounts as $account) {
            expect($account->code[0])->toBe($ranges[$account->type->value], "account {$account->code}");
        }
    });

    it('marks header accounts non-postable and links children to parents', function (): void {
        $assets = Account::query()->where('code', '1000')->firstOrFail();
        $bank = Account::query()->where('code', '1120')->with('parent')->firstOrFail();

        expect($assets->is_postable)->toBeFalse()
            ->and($bank->is_postable)->toBeTrue()
            ->and($bank->parent?->code)->toBe('1100');
    });

    it('has each system account exactly once', function (string $subtype): void {
        expect(Account::query()->where('subtype', $subtype)->count())->toBe(1);
    })->with(['accounts_receivable', 'accounts_payable', 'tax_payable', 'tax_recoverable', 'retained_earnings', 'fx_gain_loss', 'fx_unrealised']);

    it('opens the fiscal year containing today, starting in the tenant\'s start month', function (): void {
        // Today is 2026-07-15 and the year starts in July.
        $year = FiscalYear::query()->with('periods')->sole();

        expect($year->starts_on->format('Y-m-d'))->toBe('2026-07-01')
            ->and($year->ends_on->format('Y-m-d'))->toBe('2027-06-30')
            ->and($year->periods)->toHaveCount(12)
            ->and($year->periods->every(fn (Period $p) => $p->status === PeriodStatus::Open))->toBeTrue();
    });
});

describe('fiscal years and periods', function (): void {
    beforeEach(function (): void {
        LedgerFixtures::actAs(LedgerFixtures::tenant());
    });

    it('opens the next fiscal year alongside the current one', function (): void {
        app(OpenFiscalYear::class)->execute(2027);

        expect(Period::query()->count())->toBe(24);
    });

    it('refuses an overlapping fiscal year', function (): void {
        app(OpenFiscalYear::class)->execute(2026);
    })->throws(QueryException::class, 'fiscal_years');

    it('refuses an invalid period transition', function (): void {
        $period = LedgerFixtures::period('2026-03-15');
        app(TransitionPeriod::class)->execute($period, PeriodStatus::Locked);

        app(TransitionPeriod::class)->execute($period, PeriodStatus::Closed);
    })->throws(InvalidPeriodTransition::class);

    it('refuses overlapping periods at the database level', function (): void {
        $period = LedgerFixtures::period('2026-03-15');

        DB::table('periods')->insert([
            'tenant_id' => $period->tenant_id, 'fiscal_year_id' => $period->fiscal_year_id,
            'starts_on' => '2026-03-20', 'ends_on' => '2026-04-10', 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    })->throws(QueryException::class, 'periods_no_overlap');
});

describe('accounts with postings (FR-1.4)', function (): void {
    beforeEach(function (): void {
        LedgerFixtures::actAs(LedgerFixtures::tenant());
    });

    it('cannot change type once posted to', function (): void {
        LedgerFixtures::post();

        DB::table('accounts')->where('id', LedgerFixtures::account('1120'))->update(['type' => 'expense']);
    })->throws(QueryException::class, 'account_has_postings');

    it('can change type while it has no postings', function (): void {
        DB::table('accounts')->where('id', LedgerFixtures::account('1400'))->update(['type' => 'expense']);

        expect(Account::query()->where('code', '1400')->value('type'))->toBe(AccountType::Expense);
    });

    it('cannot be deleted once posted to', function (): void {
        LedgerFixtures::post();

        DB::table('accounts')->where('id', LedgerFixtures::account('1120'))->delete();
    })->throws(QueryException::class, 'foreign key');
});
