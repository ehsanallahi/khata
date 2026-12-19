<?php

declare(strict_types=1);

namespace App\Exceptions;

final class DocumentNotDraft extends DomainRuleViolation
{
    public function __construct(string $message = 'Only a draft can be changed or deleted. Void or credit the document instead.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'document_not_draft';
    }
}
