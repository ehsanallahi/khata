<?php

declare(strict_types=1);

namespace App\Exceptions;

final class InvalidBankAmount extends DomainRuleViolation
{
    public function __construct(string $message = 'A payment into a bank account in another currency needs the amount that reached the bank.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'invalid_bank_amount';
    }
}
