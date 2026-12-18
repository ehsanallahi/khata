<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Posting\Ports;

use DateTimeImmutable;
use RaviStack\Ledger\Posting\Views\PeriodView;

interface Periods
{
    /**
     * The period whose date range contains $date, or null if none does.
     */
    public function periodFor(DateTimeImmutable $date): ?PeriodView;
}
