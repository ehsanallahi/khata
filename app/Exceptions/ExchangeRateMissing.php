<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ExchangeRateMissing extends DomainRuleViolation
{
    public function __construct(string $message = 'No exchange rate is recorded for this currency on or before this date.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'exchange_rate_missing';
    }
}
