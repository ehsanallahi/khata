<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * An account with posted lines keeps its type and currency, and cannot become a
 * parent (FR-1.3, FR-1.4). Archive it instead.
 */
final class AccountHasPostings extends DomainRuleViolation
{
    public function __construct(string $message = 'The account has posted lines, so this change is not allowed.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'account_has_postings';
    }
}
