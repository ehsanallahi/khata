<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Archiving a parent would leave active accounts under a hidden header.
 */
final class AccountHasActiveChildren extends DomainRuleViolation
{
    public function __construct(string $message = 'Archive the sub-accounts first.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'account_has_active_children';
    }
}
