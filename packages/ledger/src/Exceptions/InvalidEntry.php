<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

final class InvalidEntry extends LedgerException
{
    public static function because(string $reason): self
    {
        return new self('Invalid journal entry: '.$reason);
    }

    public function errorCode(): string
    {
        return 'invalid_entry';
    }
}
