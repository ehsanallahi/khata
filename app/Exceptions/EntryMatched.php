<?php

declare(strict_types=1);

namespace App\Exceptions;

final class EntryMatched extends DomainRuleViolation
{
    public function __construct(string $message = 'The entry has a bank line matched to a statement; unmatch it before reversing.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'entry_matched';
    }
}
