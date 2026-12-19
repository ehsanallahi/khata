<?php

declare(strict_types=1);

namespace App\Exceptions;

final class DocumentTotalZero extends DomainRuleViolation
{
    public function __construct(string $message = 'A document must total more than zero to post.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'document_total_zero';
    }
}
