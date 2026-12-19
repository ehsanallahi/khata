<?php

declare(strict_types=1);

namespace App\Documents;

use App\Exceptions\ExchangeRateMissing;
use App\Models\ExchangeRate as ExchangeRateModel;
use App\Tenancy\TenantContext;
use DateTimeInterface;
use RaviStack\Ledger\Money\ExchangeRate;

/**
 * The rate a document or payment in $currency uses on $date: the one given,
 * or else the latest recorded rate on or before that date (FR-8.3). A
 * base-currency document always uses 1.
 */
final readonly class ExchangeRates
{
    public function __construct(private TenantContext $context) {}

    public function resolve(string $currency, DateTimeInterface $date, ?string $given = null): ExchangeRate
    {
        $base = $this->context->tenant()->base_currency;

        if ($currency === $base) {
            return ExchangeRate::one();
        }

        if ($given !== null) {
            return new ExchangeRate($given);
        }

        $rate = ExchangeRateModel::query()
            ->where('base', $currency)
            ->where('quote', $base)
            ->where('rate_date', '<=', $date->format('Y-m-d'))
            ->orderByDesc('rate_date')
            ->value('rate');

        if (! is_string($rate)) {
            throw new ExchangeRateMissing("No {$currency}/{$base} rate is recorded on or before {$date->format('Y-m-d')}.");
        }

        return new ExchangeRate($rate);
    }
}
