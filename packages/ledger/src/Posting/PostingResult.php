<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Posting;

final readonly class PostingResult
{
    public function __construct(
        public int $entryId,
        public int $entryNumber,
        public int $periodId,
    ) {}
}
