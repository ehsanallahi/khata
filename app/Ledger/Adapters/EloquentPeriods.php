<?php

declare(strict_types=1);

namespace App\Ledger\Adapters;

use App\Models\Period;
use DateTimeImmutable;
use RaviStack\Ledger\Posting\Ports\Periods;
use RaviStack\Ledger\Posting\Views\PeriodView;

final class EloquentPeriods implements Periods
{
    public function periodFor(DateTimeImmutable $date): ?PeriodView
    {
        $day = $date->format('Y-m-d');

        $period = Period::query()
            ->where('starts_on', '<=', $day)
            ->where('ends_on', '>=', $day)
            // Held until the posting commits, so closing or locking this
            // period waits for in-flight postings instead of racing them.
            ->sharedLock()
            ->first(['id', 'status']);

        return $period === null ? null : new PeriodView($period->id, $period->status);
    }
}
