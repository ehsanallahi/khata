<?php

declare(strict_types=1);

namespace App\Exceptions;

final class EntryReconciled extends DomainRuleViolation
{
    public function __construct(string $message = 'The entry is cleared in a finalised reconciliation; unlock it before reversing.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'entry_reconciled';
    }
}
