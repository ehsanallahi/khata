<?php

declare(strict_types=1);

namespace App\Actions\ExchangeRates;

use App\ExchangeRates\RateProvider;
use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\Vendor;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * FR-8.3: fetch the day's rate into the base currency for every foreign
 * currency the current tenant uses (on a customer, vendor or bank account).
 * A rate already recorded for the published date, by hand or by an earlier
 * fetch, is kept: rates are never overwritten.
 */
final readonly class FetchExchangeRates
{
    public function __construct(
        private RateProvider $provider,
        private RecordExchangeRate $record,
        private TenantContext $context,
    ) {}

    /**
     * @return list<ExchangeRate> the rates recorded
     */
    public function execute(CarbonImmutable $date): array
    {
        $base = $this->context->tenant()->base_currency;
        $recorded = [];

        foreach ($this->foreignCurrencies($base) as $currency) {
            $fetched = $this->provider->rate($currency, $base, $date);

            if ($fetched === null) {
                continue;
            }

            $exists = ExchangeRate::query()
                ->where('base', $currency)
                ->where('quote', $base)
                ->where('rate_date', $fetched->date->format('Y-m-d'))
                ->exists();

            if (! $exists) {
                $recorded[] = $this->record->execute($currency, $base, $fetched->rate, $fetched->date->format('Y-m-d'));
            }
        }

        return $recorded;
    }

    /**
     * @return list<string>
     */
    private function foreignCurrencies(string $base): array
    {
        $currencies = Customer::query()->distinct()->pluck('currency')
            ->merge(Vendor::query()->distinct()->pluck('currency'))
            ->merge(BankAccount::query()->distinct()->pluck('currency'))
            ->map(static fn (mixed $code): string => (string) $code)
            ->reject(static fn (string $code): bool => $code === $base)
            ->unique()
            ->sort()
            ->all();

        return array_values($currencies);
    }
}
