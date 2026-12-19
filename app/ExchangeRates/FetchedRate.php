<?php

declare(strict_types=1);

namespace App\ExchangeRates;

use Carbon\CarbonImmutable;

final readonly class FetchedRate
{
    /**
     * @param  string  $rate  decimal string, at most 8 decimal places
     * @param  CarbonImmutable  $date  the day the source published it, which may be before the day asked for
     */
    public function __construct(
        public string $rate,
        public CarbonImmutable $date,
    ) {}
}
