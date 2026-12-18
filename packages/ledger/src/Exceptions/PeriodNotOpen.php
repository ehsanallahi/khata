<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

use DateTimeImmutable;
use RaviStack\Ledger\Period\PeriodStatus;

final class PeriodNotOpen extends LedgerException
{
    public function __construct(DateTimeImmutable $date, PeriodStatus $status)
    {
        parent::__construct(sprintf('The period containing %s is %s; nothing can be posted into it.', $date->format('Y-m-d'), $status->value));
    }

    public function errorCode(): string
    {
        return 'period_not_open';
    }
}
