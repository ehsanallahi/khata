<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ReconciliationIncomplete extends DomainRuleViolation
{
    public function __construct(string $message = 'Every statement line up to the statement date must be matched or excluded.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'reconciliation_incomplete';
    }
}
