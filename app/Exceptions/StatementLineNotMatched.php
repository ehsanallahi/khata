<?php

declare(strict_types=1);

namespace App\Exceptions;

final class StatementLineNotMatched extends DomainRuleViolation
{
    public function __construct(string $message = 'The statement line is not matched.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'statement_line_not_matched';
    }
}
