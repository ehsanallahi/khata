<?php

declare(strict_types=1);

namespace App\Exceptions;

final class BankAccountReconciled extends DomainRuleViolation
{
    public function __construct(string $message = 'The bank account has reconciliations, so its opening balance and start date are fixed.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'bank_account_reconciled';
    }
}
