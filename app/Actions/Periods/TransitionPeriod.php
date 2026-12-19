<?php

declare(strict_types=1);

namespace App\Actions\Periods;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Exceptions\FiscalYearClosed;
use App\Models\FiscalYear;
use App\Models\Period;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Period\PeriodStatus;

/**
 * Close (open → closed), reopen (closed → open) or lock (→ locked, forever).
 * Who may do which is a policy concern (FR-8.4), checked by the caller.
 */
final readonly class TransitionPeriod
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Period $period, PeriodStatus $to): Period
    {
        return DB::transaction(function () use ($period, $to): Period {
            // FOR UPDATE waits for postings holding a share lock on this row.
            $locked = Period::query()->lockForUpdate()->findOrFail($period->id);

            $locked->status->assertCanTransitionTo($to);

            if ($to === PeriodStatus::Open && FiscalYear::query()->findOrFail($locked->fiscal_year_id)->isClosed()) {
                throw new FiscalYearClosed('The period belongs to a closed fiscal year, so it cannot reopen.');
            }
            $before = $locked->auditSnapshot();
            $locked->update(['status' => $to]);

            $event = match ($to) {
                PeriodStatus::Open => AuditEvent::Reopened,
                PeriodStatus::Closed => AuditEvent::Closed,
                PeriodStatus::Locked => AuditEvent::Locked,
            };
            $this->audit->record($event, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
