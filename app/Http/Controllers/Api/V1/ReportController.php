<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportRequest;
use App\Ledger\Queries\AccountLedger;
use App\Models\Account;
use App\Reports\AgedReport;
use App\Reports\BalanceSheet;
use App\Reports\ProfitAndLoss;
use App\Reports\ReportPdf;
use App\Reports\TaxSummary;
use App\Support\Csv;
use App\Support\MoneyFormatter;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-7.2 to FR-7.6: Profit & Loss, Balance Sheet, General Ledger, Aged
 * Receivables, Aged Payables, and Tax Summary with CSV and PDF exports.
 */
final class ReportController extends Controller
{
    public function profitLoss(ReportRequest $request, ProfitAndLoss $query, TenantContext $context): JsonResponse|StreamedResponse|Response
    {
        Gate::authorize('view-reports');

        $today = $context->today();
        $from = $request->filled('from') ? CarbonImmutable::parse($request->string('from')->toString()) : $today->startOfMonth();
        $to = $request->filled('to') ? CarbonImmutable::parse($request->string('to')->toString()) : $today;

        [$compareFrom, $compareTo] = $this->resolveCompareRange($request, $from, $to);
        $report = $query->between($from, $to, $compareFrom, $compareTo);
        $hasCompare = $compareFrom !== null && $compareTo !== null;

        $export = $request->input('export');
        if ($export === 'csv' || $export === 'pdf') {
            $rows = [];
            $rows[] = ['kind' => 'section', 'cells' => $hasCompare ? ['', 'Income', '', ''] : ['', 'Income', '']];
            foreach ($report['income'] as $r) {
                $cells = [$r['code'], $r['name'], $r['amount']->toDecimalString()];
                if ($hasCompare) {
                    $cells[] = $r['compare']?->toDecimalString() ?? '0.00';
                }
                $rows[] = ['cells' => $cells];
            }
            $incTotal = ['', 'Total Income', $report['total_income']->toDecimalString()];
            if ($hasCompare) {
                $incTotal[] = $report['compare_total_income']?->toDecimalString() ?? '0.00';
            }
            $rows[] = ['kind' => 'total', 'cells' => $incTotal];

            $rows[] = ['kind' => 'section', 'cells' => $hasCompare ? ['', 'Expenses', '', ''] : ['', 'Expenses', '']];
            foreach ($report['expenses'] as $r) {
                $cells = [$r['code'], $r['name'], $r['amount']->toDecimalString()];
                if ($hasCompare) {
                    $cells[] = $r['compare']?->toDecimalString() ?? '0.00';
                }
                $rows[] = ['cells' => $cells];
            }
            $expTotal = ['', 'Total Expenses', $report['total_expenses']->toDecimalString()];
            if ($hasCompare) {
                $expTotal[] = $report['compare_total_expenses']?->toDecimalString() ?? '0.00';
            }
            $rows[] = ['kind' => 'total', 'cells' => $expTotal];

            $netTotal = ['', 'Net Profit', $report['net_profit']->toDecimalString()];
            if ($hasCompare) {
                $netTotal[] = $report['compare_net_profit']?->toDecimalString() ?? '0.00';
            }
            $rows[] = ['kind' => 'total', 'cells' => $netTotal];

            if ($export === 'csv') {
                $headers = $hasCompare ? ['code', 'name', 'amount', 'compare'] : ['code', 'name', 'amount'];

                return Csv::download("profit-loss-{$from->format('Y-m-d')}-{$to->format('Y-m-d')}.csv", $headers, array_column($rows, 'cells'));
            }

            $columns = [
                ['label' => 'Code'],
                ['label' => 'Account'],
                ['label' => "{$from->format('Y-m-d')} – {$to->format('Y-m-d')}", 'align' => 'right'],
            ];
            if ($hasCompare) {
                $columns[] = ['label' => "{$compareFrom->format('Y-m-d')} – {$compareTo->format('Y-m-d')}", 'align' => 'right'];
            }

            return ReportPdf::download('pdf.reports.table', [
                'title' => 'Profit and Loss',
                'tenantName' => $context->tenant()->name,
                'subtitle' => "{$report['from']} to {$report['to']}",
                'columns' => $columns,
                'rows' => $rows,
            ], "profit-loss-{$to->format('Y-m-d')}.pdf");
        }

        $formatRow = static fn (array $r): array => [
            'account_id' => $r['account_id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'amount' => MoneyFormatter::toArray($r['amount']),
            'compare' => $r['compare'] === null ? null : MoneyFormatter::toArray($r['compare']),
        ];

        return new JsonResponse(['data' => [
            'type' => 'profit-loss-reports',
            'id' => "{$report['from']}:{$report['to']}",
            'attributes' => [
                'from' => $report['from'],
                'to' => $report['to'],
                'compare_from' => $report['compare_from'],
                'compare_to' => $report['compare_to'],
                'income' => array_map($formatRow, $report['income']),
                'expenses' => array_map($formatRow, $report['expenses']),
                'total_income' => MoneyFormatter::toArray($report['total_income']),
                'total_expenses' => MoneyFormatter::toArray($report['total_expenses']),
                'net_profit' => MoneyFormatter::toArray($report['net_profit']),
                'compare_total_income' => $report['compare_total_income'] === null ? null : MoneyFormatter::toArray($report['compare_total_income']),
                'compare_total_expenses' => $report['compare_total_expenses'] === null ? null : MoneyFormatter::toArray($report['compare_total_expenses']),
                'compare_net_profit' => $report['compare_net_profit'] === null ? null : MoneyFormatter::toArray($report['compare_net_profit']),
            ],
        ]]);
    }

    public function balanceSheet(ReportRequest $request, BalanceSheet $query, TenantContext $context): JsonResponse|StreamedResponse|Response
    {
        Gate::authorize('view-reports');

        $asOf = $request->filled('as_of') ? CarbonImmutable::parse($request->string('as_of')->toString()) : $context->today();
        $compareAsOf = match (true) {
            $request->filled('compare_as_of') => CarbonImmutable::parse($request->string('compare_as_of')->toString()),
            $request->input('compare') === 'prior_year' => $asOf->subYear(),
            $request->input('compare') === 'previous' => $asOf->subMonthNoOverflow()->endOfMonth(),
            default => null,
        };

        $report = $query->asOf($asOf, $compareAsOf);
        $hasCompare = $compareAsOf !== null;

        $export = $request->input('export');
        if ($export === 'csv' || $export === 'pdf') {
            $rows = [];
            $pushSection = static function (string $heading, array $items, string $totalLabel, Money $total, ?Money $compareTotal) use (&$rows, $hasCompare): void {
                $rows[] = ['kind' => 'section', 'cells' => $hasCompare ? ['', $heading, '', ''] : ['', $heading, '']];
                foreach ($items as $r) {
                    $cells = [$r['code'], $r['name'], $r['amount']->toDecimalString()];
                    if ($hasCompare) {
                        $cells[] = $r['compare']?->toDecimalString() ?? '0.00';
                    }
                    $rows[] = ['cells' => $cells];
                }
                $t = ['', $totalLabel, $total->toDecimalString()];
                if ($hasCompare) {
                    $t[] = $compareTotal?->toDecimalString() ?? '0.00';
                }
                $rows[] = ['kind' => 'total', 'cells' => $t];
            };

            $pushSection('Assets', $report['assets'], 'Total Assets', $report['total_assets'], $report['compare_total_assets']);
            $pushSection('Liabilities', $report['liabilities'], 'Total Liabilities', $report['total_liabilities'], $report['compare_total_liabilities']);

            $equityWithEarnings = [
                ...$report['equity'],
                [
                    'code' => '',
                    'name' => 'Current / Unclosed Earnings',
                    'amount' => $report['current_earnings'],
                    'compare' => $report['compare_current_earnings'],
                ],
            ];
            $pushSection('Equity', $equityWithEarnings, 'Total Equity', $report['total_equity'], $report['compare_total_equity']);

            $le = ['', 'Total Liabilities & Equity', $report['total_liabilities_and_equity']->toDecimalString()];
            if ($hasCompare) {
                $le[] = $report['compare_total_liabilities_and_equity']?->toDecimalString() ?? '0.00';
            }
            $rows[] = ['kind' => 'total', 'cells' => $le];

            if ($export === 'csv') {
                $headers = $hasCompare ? ['code', 'name', 'amount', 'compare'] : ['code', 'name', 'amount'];

                return Csv::download("balance-sheet-{$report['as_of']}.csv", $headers, array_column($rows, 'cells'));
            }

            $columns = [
                ['label' => 'Code'],
                ['label' => 'Account'],
                ['label' => $report['as_of'], 'align' => 'right'],
            ];
            if ($hasCompare) {
                $columns[] = ['label' => (string) $report['compare_as_of'], 'align' => 'right'];
            }

            return ReportPdf::download('pdf.reports.table', [
                'title' => 'Balance Sheet',
                'tenantName' => $context->tenant()->name,
                'subtitle' => "As at {$report['as_of']}",
                'columns' => $columns,
                'rows' => $rows,
            ], "balance-sheet-{$report['as_of']}.pdf");
        }

        $formatRow = static fn (array $r): array => [
            'account_id' => $r['account_id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'amount' => MoneyFormatter::toArray($r['amount']),
            'compare' => $r['compare'] === null ? null : MoneyFormatter::toArray($r['compare']),
        ];

        return new JsonResponse(['data' => [
            'type' => 'balance-sheet-reports',
            'id' => $report['as_of'],
            'attributes' => [
                'as_of' => $report['as_of'],
                'compare_as_of' => $report['compare_as_of'],
                'assets' => array_map($formatRow, $report['assets']),
                'liabilities' => array_map($formatRow, $report['liabilities']),
                'equity' => array_map($formatRow, $report['equity']),
                'current_earnings' => MoneyFormatter::toArray($report['current_earnings']),
                'compare_current_earnings' => $report['compare_current_earnings'] === null ? null : MoneyFormatter::toArray($report['compare_current_earnings']),
                'total_assets' => MoneyFormatter::toArray($report['total_assets']),
                'total_liabilities' => MoneyFormatter::toArray($report['total_liabilities']),
                'total_equity' => MoneyFormatter::toArray($report['total_equity']),
                'total_liabilities_and_equity' => MoneyFormatter::toArray($report['total_liabilities_and_equity']),
                'compare_total_assets' => $report['compare_total_assets'] === null ? null : MoneyFormatter::toArray($report['compare_total_assets']),
                'compare_total_liabilities' => $report['compare_total_liabilities'] === null ? null : MoneyFormatter::toArray($report['compare_total_liabilities']),
                'compare_total_equity' => $report['compare_total_equity'] === null ? null : MoneyFormatter::toArray($report['compare_total_equity']),
                'compare_total_liabilities_and_equity' => $report['compare_total_liabilities_and_equity'] === null ? null : MoneyFormatter::toArray($report['compare_total_liabilities_and_equity']),
            ],
        ]]);
    }

    public function generalLedger(ReportRequest $request, AccountLedger $query, TenantContext $context): JsonResponse|StreamedResponse|Response
    {
        Gate::authorize('view-reports');

        $account = $request->filled('account_id')
            ? Account::query()->findOrFail($request->integer('account_id'))
            : Account::query()->where('is_postable', true)->orderBy('code')->firstOrFail();

        $today = $context->today();
        $from = $request->filled('from') ? CarbonImmutable::parse($request->string('from')->toString()) : $today->startOfMonth();
        $to = $request->filled('to') ? CarbonImmutable::parse($request->string('to')->toString()) : $today;

        $currency = new Currency($context->tenant()->base_currency);
        $export = $request->input('export');
        $perPage = ($export === 'csv' || $export === 'pdf') ? 5000 : min(200, max(1, $request->integer('per_page', 100)));
        $page = max(1, $request->integer('page', 1));

        $ledger = $query->between($account, $from, $to, $perPage, $page);

        if ($export === 'csv' || $export === 'pdf') {
            $rows = [];
            $rows[] = ['kind' => 'section', 'cells' => [$from->format('Y-m-d'), '', 'Opening balance', '', '', '', $ledger['opening']->toDecimalString()]];
            foreach ($ledger['lines']->items() as $line) {
                $rows[] = ['cells' => [
                    $line->entry_date,
                    '#'.$line->entry_number,
                    $line->description,
                    $line->reference ?? '',
                    Money::of($line->debit, $currency)->toDecimalString(),
                    Money::of($line->credit, $currency)->toDecimalString(),
                    Money::of($line->running, $currency)->toDecimalString(),
                ]];
            }
            $rows[] = ['kind' => 'total', 'cells' => [$to->format('Y-m-d'), '', 'Closing balance', '', '', '', $ledger['closing']->toDecimalString()]];

            if ($export === 'csv') {
                return Csv::download(
                    "general-ledger-{$account->code}-{$to->format('Y-m-d')}.csv",
                    ['date', 'entry', 'description', 'reference', 'debit', 'credit', 'balance'],
                    array_column($rows, 'cells'),
                );
            }

            return ReportPdf::download('pdf.reports.table', [
                'title' => "General Ledger — {$account->code} {$account->name}",
                'tenantName' => $context->tenant()->name,
                'subtitle' => "{$from->format('Y-m-d')} to {$to->format('Y-m-d')}",
                'columns' => [
                    ['label' => 'Date'],
                    ['label' => 'Entry'],
                    ['label' => 'Description'],
                    ['label' => 'Ref'],
                    ['label' => 'Debit', 'align' => 'right'],
                    ['label' => 'Credit', 'align' => 'right'],
                    ['label' => 'Balance', 'align' => 'right'],
                ],
                'rows' => $rows,
            ], "general-ledger-{$account->code}-{$to->format('Y-m-d')}.pdf", landscape: true);
        }

        return new JsonResponse(['data' => [
            'type' => 'general-ledger-reports',
            'id' => (string) $account->id,
            'attributes' => [
                'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'type' => $account->type->value],
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'opening' => MoneyFormatter::toArray($ledger['opening']),
                'closing' => MoneyFormatter::toArray($ledger['closing']),
                'lines' => array_map(static fn (object $line): array => [
                    'line_id' => $line->line_id,
                    'entry_id' => $line->entry_id,
                    'entry_number' => $line->entry_number,
                    'entry_date' => $line->entry_date,
                    'description' => $line->description,
                    'reference' => $line->reference,
                    'memo' => $line->memo,
                    'debit' => MoneyFormatter::toArray(Money::of($line->debit, $currency)),
                    'credit' => MoneyFormatter::toArray(Money::of($line->credit, $currency)),
                    'running' => MoneyFormatter::toArray(Money::of($line->running, $currency)),
                ], $ledger['lines']->items()),
                'meta' => [
                    'current_page' => $ledger['lines']->currentPage(),
                    'last_page' => $ledger['lines']->lastPage(),
                    'per_page' => $ledger['lines']->perPage(),
                    'total' => $ledger['lines']->total(),
                    // First and last row numbers on this page, as every list sends.
                    'from' => $ledger['lines']->firstItem(),
                    'to' => $ledger['lines']->lastItem(),
                ],
            ],
        ]]);
    }

    public function agedReceivables(ReportRequest $request, AgedReport $query, TenantContext $context): JsonResponse|StreamedResponse|Response
    {
        return $this->aged($request, $query, $context, 'receivables');
    }

    public function agedPayables(ReportRequest $request, AgedReport $query, TenantContext $context): JsonResponse|StreamedResponse|Response
    {
        return $this->aged($request, $query, $context, 'payables');
    }

    public function taxSummary(ReportRequest $request, TaxSummary $query, TenantContext $context): JsonResponse|StreamedResponse|Response
    {
        Gate::authorize('view-reports');

        $today = $context->today();
        $from = $request->filled('from') ? CarbonImmutable::parse($request->string('from')->toString()) : $today->startOfMonth();
        $to = $request->filled('to') ? CarbonImmutable::parse($request->string('to')->toString()) : $today;

        $report = $query->between($from, $to);

        $export = $request->input('export');
        if ($export === 'csv' || $export === 'pdf') {
            $rows = array_map(static fn (array $r): array => ['cells' => [
                $r['name'],
                $r['rate'] === null ? '—' : rtrim(rtrim($r['rate'], '0'), '.').'%',
                $r['sales_net']->toDecimalString(),
                $r['collected_tax']->toDecimalString(),
                $r['purchases_net']->toDecimalString(),
                $r['paid_tax']->toDecimalString(),
                $r['net_tax']->toDecimalString(),
            ]], $report['rows']);

            $t = $report['totals'];
            $rows[] = ['kind' => 'total', 'cells' => [
                'Total',
                '',
                $t['sales_net']->toDecimalString(),
                $t['collected_tax']->toDecimalString(),
                $t['purchases_net']->toDecimalString(),
                $t['paid_tax']->toDecimalString(),
                $t['net_tax']->toDecimalString(),
            ]];

            if ($export === 'csv') {
                return Csv::download(
                    "tax-summary-{$report['from']}-{$report['to']}.csv",
                    ['tax_rate', 'rate', 'sales_net', 'collected_tax', 'purchases_net', 'paid_tax', 'net_tax'],
                    array_column($rows, 'cells'),
                );
            }

            return ReportPdf::download('pdf.reports.table', [
                'title' => 'Tax Summary',
                'tenantName' => $context->tenant()->name,
                'subtitle' => "{$report['from']} to {$report['to']}",
                'columns' => [
                    ['label' => 'Tax Rate'],
                    ['label' => 'Rate', 'align' => 'right'],
                    ['label' => 'Net Sales', 'align' => 'right'],
                    ['label' => 'Collected Tax', 'align' => 'right'],
                    ['label' => 'Net Purchases', 'align' => 'right'],
                    ['label' => 'Paid Tax', 'align' => 'right'],
                    ['label' => 'Net Tax', 'align' => 'right'],
                ],
                'rows' => $rows,
            ], "tax-summary-{$report['to']}.pdf", landscape: true);
        }

        return new JsonResponse(['data' => [
            'type' => 'tax-summary-reports',
            'id' => "{$report['from']}:{$report['to']}",
            'attributes' => [
                'from' => $report['from'],
                'to' => $report['to'],
                'rows' => array_map(static fn (array $r): array => [
                    'tax_rate_id' => $r['tax_rate_id'],
                    'name' => $r['name'],
                    'rate' => $r['rate'],
                    'sales_net' => MoneyFormatter::toArray($r['sales_net']),
                    'collected_tax' => MoneyFormatter::toArray($r['collected_tax']),
                    'purchases_net' => MoneyFormatter::toArray($r['purchases_net']),
                    'paid_tax' => MoneyFormatter::toArray($r['paid_tax']),
                    'net_tax' => MoneyFormatter::toArray($r['net_tax']),
                ], $report['rows']),
                'totals' => array_map(MoneyFormatter::toArray(...), $report['totals']),
            ],
        ]]);
    }

    /**
     * @param  'receivables'|'payables'  $kind
     */
    private function aged(ReportRequest $request, AgedReport $query, TenantContext $context, string $kind): JsonResponse|StreamedResponse|Response
    {
        Gate::authorize('view-reports');

        $asOf = $request->filled('as_of') ? CarbonImmutable::parse($request->string('as_of')->toString()) : $context->today();
        $report = $query->asOf($kind, $asOf);

        $export = $request->input('export');
        if ($export === 'csv' || $export === 'pdf') {
            $rows = array_map(static fn (array $p): array => ['cells' => [
                $p['name'],
                $p['current']->toDecimalString(),
                $p['days_1_30']->toDecimalString(),
                $p['days_31_60']->toDecimalString(),
                $p['days_61_90']->toDecimalString(),
                $p['over_90']->toDecimalString(),
                $p['total']->toDecimalString(),
            ]], $report['parties']);

            $t = $report['totals'];
            $rows[] = ['kind' => 'total', 'cells' => [
                'Total',
                $t['current']->toDecimalString(),
                $t['days_1_30']->toDecimalString(),
                $t['days_31_60']->toDecimalString(),
                $t['days_61_90']->toDecimalString(),
                $t['over_90']->toDecimalString(),
                $t['total']->toDecimalString(),
            ]];

            $slug = "aged-{$kind}-{$report['as_of']}";
            if ($export === 'csv') {
                return Csv::download("{$slug}.csv", ['party', 'current', '1_30', '31_60', '61_90', 'over_90', 'total'], array_column($rows, 'cells'));
            }

            return ReportPdf::download('pdf.reports.table', [
                'title' => $kind === 'receivables' ? 'Aged Receivables' : 'Aged Payables',
                'tenantName' => $context->tenant()->name,
                'subtitle' => "As at {$report['as_of']}",
                'columns' => [
                    ['label' => $kind === 'receivables' ? 'Customer' : 'Vendor'],
                    ['label' => 'Current', 'align' => 'right'],
                    ['label' => '1–30', 'align' => 'right'],
                    ['label' => '31–60', 'align' => 'right'],
                    ['label' => '61–90', 'align' => 'right'],
                    ['label' => 'Over 90', 'align' => 'right'],
                    ['label' => 'Total', 'align' => 'right'],
                ],
                'rows' => $rows,
            ], "{$slug}.pdf", landscape: true);
        }

        return new JsonResponse(['data' => [
            'type' => "aged-{$kind}-reports",
            'id' => $report['as_of'],
            'attributes' => [
                'kind' => $report['kind'],
                'as_of' => $report['as_of'],
                'parties' => array_map(static fn (array $p): array => [
                    'party_id' => $p['party_id'],
                    'name' => $p['name'],
                    'current' => MoneyFormatter::toArray($p['current']),
                    'days_1_30' => MoneyFormatter::toArray($p['days_1_30']),
                    'days_31_60' => MoneyFormatter::toArray($p['days_31_60']),
                    'days_61_90' => MoneyFormatter::toArray($p['days_61_90']),
                    'over_90' => MoneyFormatter::toArray($p['over_90']),
                    'total' => MoneyFormatter::toArray($p['total']),
                ], $report['parties']),
                'totals' => array_map(MoneyFormatter::toArray(...), $report['totals']),
            ],
        ]]);
    }

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function resolveCompareRange(ReportRequest $request, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($request->filled('compare_from') && $request->filled('compare_to')) {
            return [
                CarbonImmutable::parse($request->string('compare_from')->toString()),
                CarbonImmutable::parse($request->string('compare_to')->toString()),
            ];
        }

        $pair = ProfitAndLoss::comparativeRange($from, $to, $request->input('compare'));

        return $pair ?? [null, null];
    }
}
