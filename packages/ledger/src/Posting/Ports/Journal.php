<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Posting\Ports;

use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Posting\Views\StoredEntry;

/**
 * Persistence for journal entries. The implementation must not offer any way
 * to change a posted entry: the only write to a posted entry is creating it.
 */
interface Journal
{
    /**
     * Store an entry and its lines as a draft. Returns its id.
     */
    public function insertDraft(JournalEntry $entry): int;

    /**
     * The next entry number for this ledger. Gapless: called inside the
     * posting transaction, so a rolled-back posting releases its number.
     */
    public function nextEntryNumber(): int;

    /**
     * Flip a draft to posted, assigning its period and number.
     */
    public function markPosted(int $entryId, int $periodId, int $entryNumber): void;

    public function find(int $entryId): ?StoredEntry;
}
