<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\ExchangeRates\FetchExchangeRates;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * FR-8.3: the scheduled rate fetch, for every tenant. Off unless
 * KHATA_RATES_PROVIDER is set. One tenant's failure is reported and the rest
 * still run; any failure makes the run fail, so the scheduler surfaces it.
 */
final class FetchExchangeRatesCommand extends Command
{
    protected $signature = 'rates:fetch
        {--date= : Fetch for this date (Y-m-d) instead of today}
        {--tenant= : Only this tenant id}';

    protected $description = 'Fetch daily exchange rates into each tenant\'s base currency';

    public function handle(TenantContext $context): int
    {
        if (config('khata.rates.provider') === null) {
            $this->info('No rate provider is configured (KHATA_RATES_PROVIDER); nothing fetched.');

            return self::SUCCESS;
        }

        // Resolved only now: binding the provider fails when none is configured.
        $fetch = app(FetchExchangeRates::class);

        $date = $this->option('date') === null ? CarbonImmutable::today() : CarbonImmutable::parse((string) $this->option('date'));
        $tenants = Tenant::query()
            ->when($this->option('tenant') !== null, fn ($q) => $q->whereKey((int) $this->option('tenant')))
            ->orderBy('id')
            ->get();
        $failed = false;

        foreach ($tenants as $tenant) {
            try {
                $recorded = $context->runAs($tenant, fn (): array => $fetch->execute($date));
                $this->line(sprintf('%s: %d rate(s) recorded.', $tenant->name, count($recorded)));
            } catch (Throwable $e) {
                $failed = true;
                report($e);
                $this->error("{$tenant->name}: {$e->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
