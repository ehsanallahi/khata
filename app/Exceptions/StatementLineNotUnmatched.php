<?php

declare(strict_types=1);

namespace App\Exceptions;

final class StatementLineNotUnmatched extends DomainRuleViolation
{
    public function __construct(string $message = 'The statement line is already matched or excluded; unmatch it first.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'statement_line_not_unmatched';
    }
}
