<?php

declare(strict_types=1);

namespace App\Exceptions;

final class StatementLineReconciled extends DomainRuleViolation
{
    public function __construct(string $message = 'The statement line is in a finalised reconciliation; unlock it first.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'statement_line_reconciled';
    }
}
