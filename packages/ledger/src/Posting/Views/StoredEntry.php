<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Posting\Views;

use RaviStack\Ledger\Journal\JournalEntry;

final readonly class StoredEntry
{
    public function __construct(
        public int $id,
        public bool $posted,
        public bool $reversed,
        public JournalEntry $entry,
    ) {}
}
