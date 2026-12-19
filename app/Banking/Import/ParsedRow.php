<?php

declare(strict_types=1);

namespace App\Banking\Import;

/** One CSV row read as a statement line, before it is stored. */
final readonly class ParsedRow
{
    public function __construct(
        /** 1-based row number in the file, header rows included. */
        public int $row,
        /** Y-m-d */
        public string $date,
        public string $description,
        public ?string $reference,
        public int $amount,
        public ?int $balance,
    ) {}
}
