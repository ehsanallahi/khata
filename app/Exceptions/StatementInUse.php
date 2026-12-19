<?php

declare(strict_types=1);

namespace App\Exceptions;

final class StatementInUse extends DomainRuleViolation
{
    public function __construct(string $message = 'Lines of this statement are matched, excluded or reconciled, so it cannot be deleted.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'statement_in_use';
    }
}
