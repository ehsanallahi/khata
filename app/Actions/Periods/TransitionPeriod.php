<?php

declare(strict_types=1);

namespace App\Actions\Periods;

use App\Models\Period;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Period\PeriodStatus;

/**
 * Close (open → closed), reopen (closed → open) or lock (→ locked, forever).
 * Who may do which is a policy concern (FR-8.4), checked by the caller.
 */
final class TransitionPeriod
{
    public function execute(Period $period, PeriodStatus $to): Period
    {
        return DB::transaction(function () use ($period, $to): Period {
            // FOR UPDATE waits for postings holding a share lock on this row.
            $locked = Period::query()->lockForUpdate()->findOrFail($period->id);

            $locked->status->assertCanTransitionTo($to);
            $locked->update(['status' => $to]);

            return $locked;
        });
    }
}
