<?php

declare(strict_types=1);

namespace App\Exceptions;

final class StatementEmpty extends DomainRuleViolation
{
    public function __construct(string $message = 'The file has no transactions to import.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'statement_empty';
    }
}
