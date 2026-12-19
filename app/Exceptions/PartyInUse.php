<?php

declare(strict_types=1);

namespace App\Exceptions;

final class PartyInUse extends DomainRuleViolation
{
    public function __construct(string $message = 'The customer or vendor has documents and cannot be deleted. Archive it instead.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'party_in_use';
    }
}
