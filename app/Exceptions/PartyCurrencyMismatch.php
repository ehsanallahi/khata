<?php

declare(strict_types=1);

namespace App\Exceptions;

final class PartyCurrencyMismatch extends DomainRuleViolation
{
    public function __construct(string $message = 'The currency must match the customer or vendor, and the bank account.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'party_currency_mismatch';
    }
}
