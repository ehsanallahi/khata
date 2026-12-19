<?php

declare(strict_types=1);

namespace App\Documents;

use App\Models\Customer;
use App\Models\Vendor;

/**
 * A customer or vendor with its derived balances, for presentation.
 */
final readonly class PartyView
{
    public function __construct(
        public Customer|Vendor $party,
        public int $outstanding,
        public int $credit,
    ) {}
}
