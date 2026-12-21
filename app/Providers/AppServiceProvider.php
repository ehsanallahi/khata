<?php

declare(strict_types=1);

namespace App\Providers;

use App\ExchangeRates\FrankfurterProvider;
use App\ExchangeRates\RateProvider;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RateProvider::class, function (): RateProvider {
            $provider = config('khata.rates.provider');

            return match ($provider) {
                'frankfurter' => new FrankfurterProvider((string) config('khata.rates.frankfurter_url')),
                default => throw new InvalidArgumentException("Unknown exchange-rate provider \"{$provider}\"."),
            };
        });
    }

    public function boot(): void
    {
        // §2: dates are immutable everywhere.
        Date::use(CarbonImmutable::class);

        // Lazy loading, silently discarded attributes and missing attributes
        // throw outside production. In tests this is the N+1 guard (§6).
        Model::shouldBeStrict(! $this->app->isProduction());

        DB::prohibitDestructiveCommands($this->app->isProduction());

        // FR-8.4: every member, viewers included, reads reports and the
        // audit trail. Abilities with no model behind them live here.
        Gate::define('view-reports', fn (User $user): bool => app(TenantContext::class)->role() !== null);
        Gate::define('view-audit-log', fn (User $user): bool => app(TenantContext::class)->role() !== null);

        $proxies = config('khata.trusted_proxies');
        if (is_string($proxies) && $proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map(trim(...), explode(',', $proxies)));
        }

        // §6: rate limiting on auth routes.
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)->by(
            mb_strtolower((string) $request->input('email')).'|'.$request->ip(),
        ));
    }
}
