<?php

declare(strict_types=1);

namespace App\Exceptions;

final class JournalLineAlreadyMatched extends DomainRuleViolation
{
    public function __construct(string $message = 'A journal line is already matched to another statement line.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'journal_line_already_matched';
    }
}
