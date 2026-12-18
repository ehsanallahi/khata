<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Posting\Views;

use RaviStack\Ledger\Period\PeriodStatus;

final readonly class PeriodView
{
    public function __construct(
        public int $id,
        public PeriodStatus $status,
    ) {}
}
