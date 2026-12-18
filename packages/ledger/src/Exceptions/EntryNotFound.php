<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

final class EntryNotFound extends LedgerException
{
    public function __construct(int $entryId)
    {
        parent::__construct(sprintf('Journal entry %d does not exist.', $entryId));
    }

    public function errorCode(): string
    {
        return 'entry_not_found';
    }
}
