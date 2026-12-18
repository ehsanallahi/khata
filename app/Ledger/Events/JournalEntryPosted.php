<?php

declare(strict_types=1);

namespace App\Ledger\Events;

/**
 * Dispatched inside the posting transaction, after the entry is posted.
 * Listeners run synchronously in that transaction, so whatever they write
 * commits or rolls back with the entry.
 */
final readonly class JournalEntryPosted
{
    public function __construct(
        public int $tenantId,
        public int $entryId,
    ) {}
}
