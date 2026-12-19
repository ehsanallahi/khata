<?php

declare(strict_types=1);

namespace App\Documents;

/**
 * A document's figures, all in minor units of its currency. Each line
 * carries its share of the discount and of its tax rate's tax, so the lines
 * add up to the header exactly.
 */
final readonly class Calculation
{
    /**
     * @param  list<CalculatedLine>  $lines
     */
    public function __construct(
        public array $lines,
        public int $subtotal,
        public int $discount,
        public int $tax,
        public int $total,
    ) {}
}
