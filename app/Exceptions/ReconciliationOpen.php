<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ReconciliationOpen extends DomainRuleViolation
{
    public function __construct(string $message = 'This bank account already has a reconciliation in progress.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'reconciliation_open';
    }
}
