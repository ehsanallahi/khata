<?php

declare(strict_types=1);

namespace App\Exceptions;

final class MatchAmountMismatch extends DomainRuleViolation
{
    public function __construct(string $message = 'The matched amounts do not add up to the statement line.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'match_amount_mismatch';
    }
}
