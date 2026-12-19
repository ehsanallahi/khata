<?php

declare(strict_types=1);

namespace App\Exceptions;

final class InvalidStatementDate extends DomainRuleViolation
{
    public function __construct(string $message = 'The statement date must be after the last reconciled date.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'invalid_statement_date';
    }
}
