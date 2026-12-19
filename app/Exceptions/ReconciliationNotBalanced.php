<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ReconciliationNotBalanced extends DomainRuleViolation
{
    public function __construct(string $message = 'The difference between the statement and the cleared balance is not zero.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'reconciliation_not_balanced';
    }
}
