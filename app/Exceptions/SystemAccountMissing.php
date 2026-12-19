<?php

declare(strict_types=1);

namespace App\Exceptions;

final class SystemAccountMissing extends DomainRuleViolation
{
    public function __construct(string $message = 'A required system account is missing from the chart of accounts.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'system_account_missing';
    }
}
