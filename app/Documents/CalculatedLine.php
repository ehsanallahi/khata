<?php

declare(strict_types=1);

namespace App\Documents;

final readonly class CalculatedLine
{
    public function __construct(
        public LineInput $input,
        public int $lineTotal,
        public int $discount,
        public int $tax,
    ) {}

    /** What the line posts to its account: its total less its discount share. */
    public function net(): int
    {
        return $this->lineTotal - $this->discount;
    }
}
