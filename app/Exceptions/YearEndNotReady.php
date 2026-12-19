<?php

declare(strict_types=1);

namespace App\Exceptions;

final class YearEndNotReady extends DomainRuleViolation
{
    public function __construct(string $message = 'The fiscal year cannot be closed yet.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'year_end_not_ready';
    }
}
