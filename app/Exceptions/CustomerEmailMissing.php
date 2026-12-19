<?php

declare(strict_types=1);

namespace App\Exceptions;

final class CustomerEmailMissing extends DomainRuleViolation
{
    public function __construct(string $message = 'The customer has no email address.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'customer_email_missing';
    }
}
