<?php

declare(strict_types=1);

namespace App\Exceptions;

final class InvalidBankAccount extends DomainRuleViolation
{
    public function __construct(string $message = 'A bank account must sit on an active, postable asset account in its currency.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'invalid_bank_account';
    }
}
