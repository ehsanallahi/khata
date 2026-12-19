<?php

declare(strict_types=1);

namespace App\Exceptions;

final class PartyArchived extends DomainRuleViolation
{
    public function __construct(string $message = 'The customer or vendor is archived.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'party_archived';
    }
}
