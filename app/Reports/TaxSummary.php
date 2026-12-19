<?php

declare(strict_types=1);

namespace App\Reports;

use App\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * FR-7.5: Tax summary grouping collected and paid tax by tax rate for a
 * period, computed from posted sales and purchase documents (base currency).
 */
final readonly class TaxSummary
{
    public function __construct(private TenantContext $context) {}

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     rows: list<array{
     *         tax_rate_id: int|null,
     *         name: string,
     *         rate: string|null,
     *         sales_net: Money,
     *         collected_tax: Money,
     *         purchases_net: Money,
     *         paid_tax: Money,
     *         net_tax: Money
     *     }>,
     *     totals: array{
     *         sales_net: Money,
     *         collected_tax: Money,
     *         purchases_net: Money,
     *         paid_tax: Money,
     *         net_tax: Money
     *     }
     * }
     */
    public function between(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $currency = new Currency($this->context->tenant()->base_currency);
        $fromDate = $from->format('Y-m-d');
        $toDate = $to->format('Y-m-d');
        $tenantId = $this->context->id();

        /** @var array<string, array{tax_rate_id: int|null, name: string, rate: string|null, sales_net: int, collected: int, purchases_net: int, paid: int}> $groups */
        $groups = [];
        $accumulate = function (string $docTable, string $lineTable, string $fk, string $dateCol, string $status, int $sign, string $bucket) use ($tenantId, $fromDate, $toDate, &$groups): void {
            $rows = DB::table("{$lineTable} as l")
                ->join("{$docTable} as d", 'd.id', '=', "l.{$fk}")
                ->leftJoin('tax_rates as tr', 'tr.id', '=', 'l.tax_rate_id')
                ->where('d.tenant_id', $tenantId)
                ->where('d.status', $status)
                ->whereBetween("d.{$dateCol}", [$fromDate, $toDate])
                ->groupBy('l.tax_rate_id', 'tr.name', 'tr.rate')
                ->get([
                    'l.tax_rate_id',
                    'tr.name as rate_name',
                    'tr.rate as rate_value',
                    DB::raw('sum(round((l.line_total_minor - l.discount_minor) * coalesce(d.fx_rate, 1)))::bigint as net_base'),
                    DB::raw('sum(round(l.tax_minor * coalesce(d.fx_rate, 1)))::bigint as tax_base'),
                ]);

            foreach ($rows as $row) {
                $rateId = $row->tax_rate_id === null ? null : (int) $row->tax_rate_id;
                $key = $rateId === null ? 'none' : (string) $rateId;
                $groups[$key] ??= [
                    'tax_rate_id' => $rateId,
                    'name' => $rateId === null ? 'No tax / Exempt' : (string) $row->rate_name,
                    'rate' => $row->rate_value === null ? null : (string) $row->rate_value,
                    'sales_net' => 0,
                    'collected' => 0,
                    'purchases_net' => 0,
                    'paid' => 0,
                ];

                $net = $sign * (int) $row->net_base;
                $tax = $sign * (int) $row->tax_base;

                if ($bucket === 'sales') {
                    $groups[$key]['sales_net'] += $net;
                    $groups[$key]['collected'] += $tax;
                } else {
                    $groups[$key]['purchases_net'] += $net;
                    $groups[$key]['paid'] += $tax;
                }
            }
        };

        $accumulate('invoices', 'invoice_lines', 'invoice_id', 'issue_date', 'issued', 1, 'sales');
        $accumulate('credit_notes', 'credit_note_lines', 'credit_note_id', 'issue_date', 'issued', -1, 'sales');
        $accumulate('bills', 'bill_lines', 'bill_id', 'bill_date', 'approved', 1, 'purchases');
        $accumulate('expenses', 'expense_lines', 'expense_id', 'expense_date', 'posted', 1, 'purchases');

        uasort($groups, static fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        $totals = ['sales_net' => 0, 'collected' => 0, 'purchases_net' => 0, 'paid' => 0];
        $out = [];

        foreach ($groups as $g) {
            $totals['sales_net'] += $g['sales_net'];
            $totals['collected'] += $g['collected'];
            $totals['purchases_net'] += $g['purchases_net'];
            $totals['paid'] += $g['paid'];

            $out[] = [
                'tax_rate_id' => $g['tax_rate_id'],
                'name' => $g['name'],
                'rate' => $g['rate'],
                'sales_net' => Money::of($g['sales_net'], $currency),
                'collected_tax' => Money::of($g['collected'], $currency),
                'purchases_net' => Money::of($g['purchases_net'], $currency),
                'paid_tax' => Money::of($g['paid'], $currency),
                'net_tax' => Money::of($g['collected'] - $g['paid'], $currency),
            ];
        }

        return [
            'from' => $fromDate,
            'to' => $toDate,
            'rows' => $out,
            'totals' => [
                'sales_net' => Money::of($totals['sales_net'], $currency),
                'collected_tax' => Money::of($totals['collected'], $currency),
                'purchases_net' => Money::of($totals['purchases_net'], $currency),
                'paid_tax' => Money::of($totals['paid'], $currency),
                'net_tax' => Money::of($totals['collected'] - $totals['paid'], $currency),
            ],
        ];
    }
}
