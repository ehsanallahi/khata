<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A parent must be an active account of the same type, and not the account
 * itself or one of its descendants.
 */
final class InvalidAccountParent extends DomainRuleViolation
{
    public function __construct(string $message = 'That account cannot be the parent.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'invalid_account_parent';
    }
}
