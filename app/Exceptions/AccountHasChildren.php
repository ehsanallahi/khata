<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A parent account cannot be deleted, and its type cannot change while its
 * children share it.
 */
final class AccountHasChildren extends DomainRuleViolation
{
    public function __construct(string $message = 'The account has sub-accounts.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'account_has_children';
    }
}
