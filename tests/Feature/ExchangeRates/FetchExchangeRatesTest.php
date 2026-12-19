<?php

declare(strict_types=1);

use App\Actions\ExchangeRates\RecordExchangeRate;
use App\Models\ExchangeRate;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Http;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

/*
| FR-8.3: the scheduled fetch records a daily rate for each foreign currency a
| tenant uses, never replaces a recorded rate, and does nothing unless a
| provider is configured. No real HTTP: the provider is faked.
*/

beforeEach(function (): void {
    config(['khata.rates.provider' => 'frankfurter', 'khata.rates.frankfurter_url' => 'https://rates.test']);
    $this->tenant = LedgerFixtures::tenant();
    LedgerFixtures::actAs($this->tenant);
    SalesFixtures::customer('EUR', 'Euro GmbH');
    SalesFixtures::vendor('GBP', 'London Ltd');
    Http::preventStrayRequests();
});

function ratesIn(Tenant $tenant): array
{
    return app(TenantContext::class)->runAs($tenant, fn (): array => ExchangeRate::query()
        ->orderBy('base')
        ->get()
        ->map(fn (ExchangeRate $r): string => "{$r->base}/{$r->quote} {$r->rate} {$r->rate_date->format('Y-m-d')}")
        ->all());
}

it('records the published rate for each foreign currency in use', function (): void {
    Http::fake([
        'rates.test/2026-07-18?from=EUR&to=USD' => Http::response(['date' => '2026-07-17', 'rates' => ['USD' => 1.0845]]),
        'rates.test/2026-07-18?from=GBP&to=USD' => Http::response(['date' => '2026-07-17', 'rates' => ['USD' => 1.2731]]),
    ]);

    $this->artisan('rates:fetch', ['--date' => '2026-07-18'])->assertSuccessful();

    // A Saturday asks for the Friday the ECB published.
    expect(ratesIn($this->tenant))->toBe([
        'EUR/USD 1.08450000 2026-07-17',
        'GBP/USD 1.27310000 2026-07-17',
    ]);
});

it('never replaces a rate already recorded for that day', function (): void {
    app(RecordExchangeRate::class)->execute('EUR', 'USD', '1.10', '2026-07-17');
    Http::fake([
        'rates.test/*from=EUR*' => Http::response(['date' => '2026-07-17', 'rates' => ['USD' => 1.0845]]),
        'rates.test/*from=GBP*' => Http::response(['date' => '2026-07-17', 'rates' => ['USD' => 1.2731]]),
    ]);

    $this->artisan('rates:fetch', ['--date' => '2026-07-17'])->assertSuccessful();

    expect(ratesIn($this->tenant))->toContain('EUR/USD 1.10000000 2026-07-17')
        ->and(ratesIn($this->tenant))->toHaveCount(2);
});

it('fails the run when the source errors, so the scheduler reports it', function (): void {
    Http::fake(['rates.test/*' => Http::response(null, 503)]);

    $this->artisan('rates:fetch', ['--date' => '2026-07-17'])->assertFailed();
    expect(ratesIn($this->tenant))->toBe([]);
});

it('does nothing when no provider is configured', function (): void {
    config(['khata.rates.provider' => null]);

    $this->artisan('rates:fetch')->assertSuccessful();
    Http::assertNothingSent();
});
