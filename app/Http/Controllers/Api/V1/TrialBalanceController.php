<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\TrialBalanceRequest;
use App\Http\Resources\TrialBalanceResource;
use App\Ledger\Queries\TrialBalance;
use App\Reports\ReportPdf;
use App\Support\Csv;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /reports/trial-balance (FR-7.1). The phase 3 gate: a manual entry
 * posts and appears here. The report viewer shell, comparatives and PDF
 * export are phase 6.
 */
final class TrialBalanceController extends Controller
{
    public function __invoke(TrialBalanceRequest $request, TrialBalance $query, TenantContext $context): TrialBalanceResource|StreamedResponse|Response
    {
        Gate::authorize('view-reports');

        $from = $request->filled('from') ? CarbonImmutable::parse($request->string('from')->toString()) : null;
        $to = $request->filled('to') ? CarbonImmutable::parse($request->string('to')->toString()) : $context->today();

        $report = $query->between($from, $to);

        if ($request->input('export') === 'csv') {
            $rows = (function () use ($report): iterable {
                foreach ($report['rows'] as $row) {
                    yield [
                        $row['code'],
                        $row['name'],
                        $row['type']->value,
                        $row['debit']->toDecimalString(),
                        $row['credit']->toDecimalString(),
                        $row['net']->toDecimalString(),
                    ];
                }
                yield [
                    null,
                    __('exports.total'),
                    null,
                    $report['total_debit']->toDecimalString(),
                    $report['total_credit']->toDecimalString(),
                    $report['total_net']->toDecimalString(),
                ];
            })();

            return Csv::download(
                'trial-balance-'.$to->format('Y-m-d').'.csv',
                ['code', 'name', 'type', 'debit', 'credit', 'net'],
                $rows,
            );
        }

        if ($request->input('export') === 'pdf') {
            $pdfRows = array_map(static fn (array $row): array => [
                'cells' => [$row['code'], $row['name'], $row['type']->value, $row['debit']->toDecimalString(), $row['credit']->toDecimalString(), $row['net']->toDecimalString()],
            ], $report['rows']);
            $pdfRows[] = [
                'kind' => 'total',
                'cells' => ['', __('exports.total'), '', $report['total_debit']->toDecimalString(), $report['total_credit']->toDecimalString(), $report['total_net']->toDecimalString()],
            ];

            return ReportPdf::download('pdf.reports.table', [
                'title' => 'Trial Balance',
                'tenantName' => $context->tenant()->name,
                'subtitle' => ($from !== null ? $from->format('Y-m-d').' to ' : 'As at ').$to->format('Y-m-d'),
                'columns' => [
                    ['label' => 'Code'],
                    ['label' => 'Account'],
                    ['label' => 'Type'],
                    ['label' => 'Debit', 'align' => 'right'],
                    ['label' => 'Credit', 'align' => 'right'],
                    ['label' => 'Net', 'align' => 'right'],
                ],
                'rows' => $pdfRows,
            ], 'trial-balance-'.$to->format('Y-m-d').'.pdf');
        }

        return new TrialBalanceResource([
            'from' => $from?->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            ...$report,
        ]);
    }
}
