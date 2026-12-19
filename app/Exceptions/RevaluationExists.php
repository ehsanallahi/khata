<?php

declare(strict_types=1);

namespace App\Exceptions;

final class RevaluationExists extends DomainRuleViolation
{
    public function __construct(string $message = 'This period has already been revalued; it is revalued once.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'revaluation_exists';
    }
}
