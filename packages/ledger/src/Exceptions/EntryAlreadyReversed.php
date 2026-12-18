<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

final class EntryAlreadyReversed extends LedgerException
{
    public function __construct(int $entryId)
    {
        parent::__construct(sprintf('Journal entry %d has already been reversed.', $entryId));
    }

    public function errorCode(): string
    {
        return 'entry_already_reversed';
    }
}
