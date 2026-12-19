<?php

declare(strict_types=1);

namespace App\Exceptions;

final class DocumentHasAllocations extends DomainRuleViolation
{
    public function __construct(string $message = 'Payments or credits are allocated to this document, so it cannot be voided. Issue a credit note instead.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'document_has_allocations';
    }
}
