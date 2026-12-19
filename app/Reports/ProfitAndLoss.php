<?php

declare(strict_types=1);

namespace App\Reports;

use App\Actions\Periods\CloseFiscalYear;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * FR-7.2: Profit and loss (income minus expenses) from posted journal lines
 * only, with optional comparative period.
 */
final readonly class ProfitAndLoss
{
    public function __construct(private TenantContext $context) {}

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     compare_from: string|null,
     *     compare_to: string|null,
     *     income: list<array{account_id: int, code: string, name: string, amount: Money, compare: Money|null}>,
     *     expenses: list<array{account_id: int, code: string, name: string, amount: Money, compare: Money|null}>,
     *     total_income: Money,
     *     total_expenses: Money,
     *     net_profit: Money,
     *     compare_total_income: Money|null,
     *     compare_total_expenses: Money|null,
     *     compare_net_profit: Money|null
     * }
     */
    public function between(
        DateTimeInterface $from,
        DateTimeInterface $to,
        ?DateTimeInterface $compareFrom = null,
        ?DateTimeInterface $compareTo = null,
    ): array {
        $currency = new Currency($this->context->tenant()->base_currency);
        $current = $this->aggregate($from, $to);
        $prior = ($compareFrom !== null && $compareTo !== null) ? $this->aggregate($compareFrom, $compareTo) : null;

        $allAccounts = [];
        foreach ($current as $id => $row) {
            $allAccounts[$id] = ['code' => $row['code'], 'name' => $row['name'], 'type' => $row['type']];
        }
        if ($prior !== null) {
            foreach ($prior as $id => $row) {
                $allAccounts[$id] ??= ['code' => $row['code'], 'name' => $row['name'], 'type' => $row['type']];
            }
        }
        uasort($allAccounts, static fn (array $a, array $b): int => $a['code'] <=> $b['code']);

        $income = [];
        $expenses = [];
        $totalIncome = Money::zero($currency);
        $totalExpenses = Money::zero($currency);
        $compareIncome = $prior === null ? null : Money::zero($currency);
        $compareExpenses = $prior === null ? null : Money::zero($currency);

        foreach ($allAccounts as $id => $meta) {
            $curNet = $current[$id]['net'] ?? 0;
            $priNet = $prior[$id]['net'] ?? 0;
            $isIncome = $meta['type'] === AccountType::Income;

            // Income is credit-normal; expense is debit-normal.
            $amount = Money::of($isIncome ? -$curNet : $curNet, $currency);
            $compare = $prior === null ? null : Money::of($isIncome ? -$priNet : $priNet, $currency);

            $row = [
                'account_id' => $id,
                'code' => $meta['code'],
                'name' => $meta['name'],
                'amount' => $amount,
                'compare' => $compare,
            ];

            if ($isIncome) {
                $income[] = $row;
                $totalIncome = $totalIncome->add($amount);
                if ($compareIncome !== null) {
                    $compareIncome = $compareIncome->add($compare);
                }
            } else {
                $expenses[] = $row;
                $totalExpenses = $totalExpenses->add($amount);
                if ($compareExpenses !== null) {
                    $compareExpenses = $compareExpenses->add($compare);
                }
            }
        }

        return [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'compare_from' => $compareFrom?->format('Y-m-d'),
            'compare_to' => $compareTo?->format('Y-m-d'),
            'income' => $income,
            'expenses' => $expenses,
            'total_income' => $totalIncome,
            'total_expenses' => $totalExpenses,
            'net_profit' => $totalIncome->subtract($totalExpenses),
            'compare_total_income' => $compareIncome,
            'compare_total_expenses' => $compareExpenses,
            'compare_net_profit' => $compareIncome !== null
                ? $compareIncome->subtract($compareExpenses)
                : null,
        ];
    }

    /**
     * Derive a comparative range from 'previous' or 'prior_year'.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public static function comparativeRange(CarbonImmutable $from, CarbonImmutable $to, ?string $mode): ?array
    {
        return match ($mode) {
            'prior_year' => [$from->subYear(), $to->subYear()],
            'previous' => (static function () use ($from, $to): array {
                $days = (int) $from->diffInDays($to) + 1;

                return [$from->subDays($days), $from->subDay()];
            })(),
            default => null,
        };
    }

    /**
     * @return array<int, array{code: string, name: string, type: AccountType, net: int}>
     */
    private function aggregate(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $rows = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.tenant_id', $this->context->id())
            ->where('e.status', 'posted')
            ->whereIn('a.type', [AccountType::Income->value, AccountType::Expense->value])
            // The year-end closing entry moves the year's result to equity; it is not income or expense.
            ->where('e.source_type', '<>', CloseFiscalYear::SOURCE)
            ->whereBetween('e.entry_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type')
            ->get([
                'a.id',
                'a.code',
                'a.name',
                'a.type',
                DB::raw('sum(l.base_debit_minor - l.base_credit_minor) as net'),
            ]);

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->id] = [
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'type' => AccountType::from((string) $row->type),
                'net' => (int) $row->net,
            ];
        }

        return $out;
    }
}
