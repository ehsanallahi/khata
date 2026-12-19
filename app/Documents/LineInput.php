<?php

declare(strict_types=1);

namespace App\Documents;

use InvalidArgumentException;
use RaviStack\Ledger\Money\Decimal;

/**
 * One document line as entered: what is sold or bought, how many, at what
 * unit price, to which account, under which tax rate.
 */
final readonly class LineInput
{
    /**
     * @param  string  $quantity  an exact decimal, up to four places
     * @param  int  $unitPrice  minor units of the document currency
     * @param  string|null  $taxRate  the rate's percentage, copied from the tax rate
     */
    public function __construct(
        public string $description,
        public string $quantity,
        public int $unitPrice,
        public int $accountId,
        public ?int $taxRateId = null,
        public ?string $taxRate = null,
    ) {
        if (bccomp(Decimal::numeric($quantity), '0', 4) <= 0) {
            throw new InvalidArgumentException('Quantity must be greater than zero.');
        }

        if ($unitPrice < 0) {
            throw new InvalidArgumentException('Unit price cannot be negative.');
        }

        if (($taxRateId === null) !== ($taxRate === null)) {
            throw new InvalidArgumentException('A tax rate id and its percentage come together.');
        }

        if ($taxRate !== null) {
            Decimal::assertNumeric($taxRate);
        }
    }
}
