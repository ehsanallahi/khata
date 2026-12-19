<?php

declare(strict_types=1);

namespace App\Actions\Periods;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Enums\FiscalYearStatus;
use App\Models\FiscalYear;
use App\Models\Period;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Period\FiscalCalendar;
use RaviStack\Ledger\Period\PeriodStatus;

/**
 * Creates a fiscal year and its twelve open monthly periods, starting in the
 * tenant's fiscal start month of the given calendar year. Overlapping years
 * are refused by an exclusion constraint.
 */
final readonly class OpenFiscalYear
{
    public function __construct(
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    public function execute(int $startingCalendarYear): FiscalYear
    {
        $calendar = new FiscalCalendar($this->context->tenant()->fiscal_year_start_month);
        $range = $calendar->yearStartingIn($startingCalendarYear);

        return DB::transaction(function () use ($calendar, $range, $startingCalendarYear): FiscalYear {
            $year = FiscalYear::query()->create([
                'starts_on' => $range->startsOn->format('Y-m-d'),
                'ends_on' => $range->endsOn->format('Y-m-d'),
                'status' => FiscalYearStatus::Open,
            ]);

            foreach ($calendar->periodsOfYearStartingIn($startingCalendarYear) as $month) {
                Period::query()->create([
                    'fiscal_year_id' => $year->id,
                    'starts_on' => $month->startsOn->format('Y-m-d'),
                    'ends_on' => $month->endsOn->format('Y-m-d'),
                    'status' => PeriodStatus::Open,
                ]);
            }

            $this->audit->record(AuditEvent::Created, $year, null, [
                ...$year->auditSnapshot(),
                'periods' => $year->periods()->count(),
            ]);

            return $year;
        });
    }
}
