<?php

declare(strict_types=1);

namespace App\Reports;

use App\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * FR-7.2: Balance sheet as at a date, from posted journal lines only, with
 * optional comparative date. Current/unclosed earnings are derived from
 * income and expense lines up to the date so Assets = Liabilities + Equity.
 */
final readonly class BalanceSheet
{
    public function __construct(private TenantContext $context) {}

    /**
     * @return array{
     *     as_of: string,
     *     compare_as_of: string|null,
     *     assets: list<array{account_id: int, code: string, name: string, amount: Money, compare: Money|null}>,
     *     liabilities: list<array{account_id: int, code: string, name: string, amount: Money, compare: Money|null}>,
     *     equity: list<array{account_id: int, code: string, name: string, amount: Money, compare: Money|null}>,
     *     current_earnings: Money,
     *     compare_current_earnings: Money|null,
     *     total_assets: Money,
     *     total_liabilities: Money,
     *     total_equity: Money,
     *     total_liabilities_and_equity: Money,
     *     compare_total_assets: Money|null,
     *     compare_total_liabilities: Money|null,
     *     compare_total_equity: Money|null,
     *     compare_total_liabilities_and_equity: Money|null
     * }
     */
    public function asOf(DateTimeInterface $asOf, ?DateTimeInterface $compareAsOf = null): array
    {
        $currency = new Currency($this->context->tenant()->base_currency);
        $current = $this->aggregate($asOf);
        $prior = $compareAsOf !== null ? $this->aggregate($compareAsOf) : null;

        $allAccounts = [];
        foreach ($current['accounts'] as $id => $row) {
            $allAccounts[$id] = ['code' => $row['code'], 'name' => $row['name'], 'type' => $row['type']];
        }
        if ($prior !== null) {
            foreach ($prior['accounts'] as $id => $row) {
                $allAccounts[$id] ??= ['code' => $row['code'], 'name' => $row['name'], 'type' => $row['type']];
            }
        }
        uasort($allAccounts, static fn (array $a, array $b): int => $a['code'] <=> $b['code']);

        $sections = [
            AccountType::Asset->value => [],
            AccountType::Liability->value => [],
            AccountType::Equity->value => [],
        ];
        $totals = [
            AccountType::Asset->value => Money::zero($currency),
            AccountType::Liability->value => Money::zero($currency),
            AccountType::Equity->value => Money::zero($currency),
        ];
        $compareTotals = $prior === null ? null : [
            AccountType::Asset->value => Money::zero($currency),
            AccountType::Liability->value => Money::zero($currency),
            AccountType::Equity->value => Money::zero($currency),
        ];

        foreach ($allAccounts as $id => $meta) {
            $typeKey = match ($meta['type']) {
                AccountType::Asset => AccountType::Asset->value,
                AccountType::Liability => AccountType::Liability->value,
                default => AccountType::Equity->value,
            };
            $curNet = $current['accounts'][$id]['net'] ?? 0;
            $priNet = $prior['accounts'][$id]['net'] ?? 0;
            $isDebitNormal = $meta['type'] === AccountType::Asset;

            $amount = Money::of($isDebitNormal ? $curNet : -$curNet, $currency);
            $compare = $prior === null ? null : Money::of($isDebitNormal ? $priNet : -$priNet, $currency);

            $sections[$typeKey][] = [
                'account_id' => $id,
                'code' => $meta['code'],
                'name' => $meta['name'],
                'amount' => $amount,
                'compare' => $compare,
            ];

            $totals[$typeKey] = $totals[$typeKey]->add($amount);
            if ($compareTotals !== null) {
                $compareTotals[$typeKey] = $compareTotals[$typeKey]->add($compare);
            }
        }

        $currentEarnings = Money::of($current['earnings'], $currency);
        $compareEarnings = $prior === null ? null : Money::of($prior['earnings'], $currency);

        $totalAssets = $totals[AccountType::Asset->value];
        $totalLiabilities = $totals[AccountType::Liability->value];
        $totalEquity = $totals[AccountType::Equity->value]->add($currentEarnings);

        $compareAssets = $compareTotals === null ? null : $compareTotals[AccountType::Asset->value];
        $compareLiabilities = $compareTotals === null ? null : $compareTotals[AccountType::Liability->value];
        $compareEquity = $compareTotals !== null
            ? $compareTotals[AccountType::Equity->value]->add($compareEarnings)
            : null;

        return [
            'as_of' => $asOf->format('Y-m-d'),
            'compare_as_of' => $compareAsOf?->format('Y-m-d'),
            'assets' => $sections[AccountType::Asset->value],
            'liabilities' => $sections[AccountType::Liability->value],
            'equity' => $sections[AccountType::Equity->value],
            'current_earnings' => $currentEarnings,
            'compare_current_earnings' => $compareEarnings,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'total_liabilities_and_equity' => $totalLiabilities->add($totalEquity),
            'compare_total_assets' => $compareAssets,
            'compare_total_liabilities' => $compareLiabilities,
            'compare_total_equity' => $compareEquity,
            'compare_total_liabilities_and_equity' => $compareLiabilities !== null
                ? $compareLiabilities->add($compareEquity)
                : null,
        ];
    }

    /**
     * @return array{
     *     accounts: array<int, array{code: string, name: string, type: AccountType, net: int}>,
     *     earnings: int
     * }
     */
    private function aggregate(DateTimeInterface $asOf): array
    {
        $rows = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.tenant_id', $this->context->id())
            ->where('e.status', 'posted')
            ->where('e.entry_date', '<=', $asOf->format('Y-m-d'))
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type')
            ->get([
                'a.id',
                'a.code',
                'a.name',
                'a.type',
                DB::raw('sum(l.base_debit_minor - l.base_credit_minor) as net'),
            ]);

        $accounts = [];
        $earnings = 0;

        foreach ($rows as $row) {
            $type = AccountType::from((string) $row->type);
            $net = (int) $row->net;

            if ($type === AccountType::Income || $type === AccountType::Expense) {
                $earnings += -$net;

                continue;
            }

            $accounts[(int) $row->id] = [
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'type' => $type,
                'net' => $net,
            ];
        }

        return ['accounts' => $accounts, 'earnings' => $earnings];
    }
}
