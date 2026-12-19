<?php

declare(strict_types=1);

namespace App\Exceptions;

final class PaymentNotPosted extends DomainRuleViolation
{
    public function __construct(string $message = 'The payment is not posted.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'payment_not_posted';
    }
}
