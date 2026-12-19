<?php

declare(strict_types=1);

namespace App\ExchangeRates;

use Carbon\CarbonImmutable;

/**
 * A source of daily exchange rates for the scheduled fetch (FR-8.3).
 */
interface RateProvider
{
    /**
     * The value of one unit of $base in $quote on $date, or on the latest
     * earlier day the source has. Null when the source has no such rate.
     */
    public function rate(string $base, string $quote, CarbonImmutable $date): ?FetchedRate;
}
