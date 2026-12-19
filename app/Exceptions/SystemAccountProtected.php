<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * System accounts (receivables, payables, tax, retained earnings, FX) cannot be
 * archived, deleted or retyped: invoices, bills and year-end close post to them.
 */
final class SystemAccountProtected extends DomainRuleViolation
{
    public function __construct(string $message = 'This is a system account other modules rely on.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'system_account_protected';
    }
}
