<?php

declare(strict_types=1);

namespace App\Exceptions;

final class DocumentNotPosted extends DomainRuleViolation
{
    public function __construct(string $message = 'The document has not been posted.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'document_not_posted';
    }
}
