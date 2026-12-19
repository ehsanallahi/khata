<?php

declare(strict_types=1);

namespace App\Exceptions;

final class FiscalYearClosed extends DomainRuleViolation
{
    public function __construct(string $message = 'The fiscal year is closed: its periods cannot reopen and it cannot be closed again.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'fiscal_year_closed';
    }
}
