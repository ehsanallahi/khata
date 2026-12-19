<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Deleting is only for accounts no journal line names, draft or posted (FR-1.2).
 */
final class AccountInUse extends DomainRuleViolation
{
    public function __construct(string $message = 'The account is used by journal lines and cannot be deleted. Archive it instead.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'account_in_use';
    }
}
