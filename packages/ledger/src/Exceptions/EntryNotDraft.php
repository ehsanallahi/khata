<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

final class EntryNotDraft extends LedgerException
{
    public function __construct(int $entryId)
    {
        parent::__construct(sprintf('Journal entry %d is posted. Posted entries are never changed; reverse it instead.', $entryId));
    }

    public function errorCode(): string
    {
        return 'entry_not_draft';
    }
}
