<?php

declare(strict_types=1);

namespace App\Exceptions;

final class CreditExceedsInvoice extends DomainRuleViolation
{
    public function __construct(string $message = 'Credit notes against an invoice cannot total more than the invoice.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'credit_exceeds_invoice';
    }
}
