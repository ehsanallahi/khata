<?php

declare(strict_types=1);

namespace App\Exceptions;

final class OverAllocated extends DomainRuleViolation
{
    public function __construct(string $message = 'The allocation is more than is open on the document or left on the payment.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'over_allocated';
    }
}
