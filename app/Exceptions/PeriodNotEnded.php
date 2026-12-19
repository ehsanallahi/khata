<?php

declare(strict_types=1);

namespace App\Exceptions;

final class PeriodNotEnded extends DomainRuleViolation
{
    public function __construct(string $message = 'That period has not ended yet.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'period_not_ended';
    }
}
