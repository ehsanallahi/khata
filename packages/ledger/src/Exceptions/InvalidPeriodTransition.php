<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

use RaviStack\Ledger\Period\PeriodStatus;

final class InvalidPeriodTransition extends LedgerException
{
    public function __construct(PeriodStatus $from, PeriodStatus $to)
    {
        parent::__construct(sprintf('A period cannot go from %s to %s.', $from->value, $to->value));
    }

    public function errorCode(): string
    {
        return 'invalid_period_transition';
    }
}
