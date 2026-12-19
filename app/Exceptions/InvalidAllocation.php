<?php

declare(strict_types=1);

namespace App\Exceptions;

final class InvalidAllocation extends DomainRuleViolation
{
    public function __construct(string $message = 'The allocation does not match the document.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'invalid_allocation';
    }
}
