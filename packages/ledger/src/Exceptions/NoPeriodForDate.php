<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

use DateTimeImmutable;

final class NoPeriodForDate extends LedgerException
{
    public function __construct(DateTimeImmutable $date)
    {
        parent::__construct(sprintf('No accounting period covers %s. Open the fiscal year first.', $date->format('Y-m-d')));
    }

    public function errorCode(): string
    {
        return 'no_period_for_date';
    }
}
