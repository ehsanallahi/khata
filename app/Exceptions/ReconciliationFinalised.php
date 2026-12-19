<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ReconciliationFinalised extends DomainRuleViolation
{
    public function __construct(string $message = 'The reconciliation is finalised; unlock it first.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'reconciliation_finalised';
    }
}
