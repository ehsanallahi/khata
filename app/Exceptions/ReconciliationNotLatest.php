<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ReconciliationNotLatest extends DomainRuleViolation
{
    public function __construct(string $message = 'Only the latest finalised reconciliation can be unlocked.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'reconciliation_not_latest';
    }
}
