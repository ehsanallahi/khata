<?php

declare(strict_types=1);

namespace App\Exceptions;

final class InvalidMatch extends DomainRuleViolation
{
    public function __construct(string $message = 'One of the journal lines cannot be matched to this statement line.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'invalid_match';
    }
}
