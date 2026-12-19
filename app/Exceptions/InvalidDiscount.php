<?php

declare(strict_types=1);

namespace App\Exceptions;

final class InvalidDiscount extends DomainRuleViolation
{
    public function __construct(string $message = 'The discount cannot be more than the subtotal.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'invalid_discount';
    }
}
