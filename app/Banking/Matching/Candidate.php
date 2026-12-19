<?php

declare(strict_types=1);

namespace App\Banking\Matching;

/** A journal line that could clear against a statement line. */
final readonly class Candidate
{
    public function __construct(
        /** The journal line id. */
        public int $id,
        /** Y-m-d */
        public string $date,
        /** Signed, in the bank's currency: debit to the bank is positive. */
        public int $amount,
        /** Entry description, reference and line memo. */
        public string $text,
    ) {}
}
