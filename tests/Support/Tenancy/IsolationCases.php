<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Actions\Accounts\SeedDefaultChart;
use App\Actions\Journal\CreateDraftEntry;
use App\Actions\Periods\OpenFiscalYear;
use App\Ledger\EntryInput;
use App\Models\Account;
use App\Models\Period;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use RaviStack\Ledger\Money\Currency;
use Tests\Support\Ledger\LedgerFixtures;

/**
 * One entry per tenant-scoped API route that addresses a record by id
 * (SRS §9 invariant test 8).
 *
 * Each entry creates a record belonging to $other and returns the request
 * that tries to reach it. RouteIsolationTest asserts a user of another tenant
 * gets 404 or 403, and fails if a tenant-scoped route has no entry here, so a
 * new route cannot ship without a cross-tenant test.
 */
final class IsolationCases
{
    /**
     * @return array<string, Closure(Tenant): array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function all(): array
    {
        return [
            // Test-only route registered by RouteIsolationTest; exercises the
            // full chain: session → ResolveTenant → route model binding → scope.
            'testing.probes.show' => fn (Tenant $other): array => [
                'GET',
                '/api/v1/_testing/probes/'.self::probeIn($other),
            ],

            'accounts.update' => fn (Tenant $other): array => [
                'PATCH', '/api/v1/accounts/'.self::accountIn($other), ['name' => 'hijacked'],
            ],
            'accounts.destroy' => fn (Tenant $other): array => [
                'DELETE', '/api/v1/accounts/'.self::accountIn($other),
            ],
            'accounts.ledger' => fn (Tenant $other): array => [
                'GET', '/api/v1/accounts/'.self::accountIn($other).'/ledger',
            ],

            'periods.close' => fn (Tenant $other): array => [
                'POST', '/api/v1/periods/'.self::periodIn($other).'/close',
            ],
            'periods.reopen' => fn (Tenant $other): array => [
                'POST', '/api/v1/periods/'.self::periodIn($other).'/reopen',
            ],
            'periods.lock' => fn (Tenant $other): array => [
                'POST', '/api/v1/periods/'.self::periodIn($other).'/lock',
            ],

            'journal-entries.show' => fn (Tenant $other): array => [
                'GET', '/api/v1/journal-entries/'.self::draftIn($other),
            ],
            'journal-entries.update' => fn (Tenant $other): array => [
                'PATCH', '/api/v1/journal-entries/'.self::draftIn($other), ['description' => 'hijacked'],
            ],
            'journal-entries.destroy' => fn (Tenant $other): array => [
                'DELETE', '/api/v1/journal-entries/'.self::draftIn($other),
            ],
            'journal-entries.post' => fn (Tenant $other): array => [
                'POST', '/api/v1/journal-entries/'.self::draftIn($other).'/post',
            ],
            'journal-entries.reverse' => fn (Tenant $other): array => [
                'POST', '/api/v1/journal-entries/'.self::postedIn($other).'/reverse',
            ],
        ];
    }

    private static function probeIn(Tenant $tenant): int
    {
        return app(TenantContext::class)->runAs(
            $tenant,
            fn (): int => Probe::query()->create(['label' => 'theirs'])->id,
        );
    }

    private static function accountIn(Tenant $tenant): int
    {
        // A leaf with no lines: deletable, so a 2xx would mean a real leak.
        return self::ledgerTenant($tenant, fn (): int => LedgerFixtures::account('5800'));
    }

    private static function periodIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => Period::query()->orderBy('starts_on')->valueOrFail('id'));
    }

    private static function draftIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, function (): int {
            $payload = LedgerFixtures::payload();

            return app(CreateDraftEntry::class)->execute(
                EntryInput::toEntry($payload, new Currency('USD')),
            )->id;
        });
    }

    private static function postedIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => LedgerFixtures::post()->id);
    }

    /**
     * Give a bare factory tenant a chart and an open fiscal year, then run
     * $callback as that tenant.
     *
     * @param  Closure(): int  $callback
     */
    private static function ledgerTenant(Tenant $tenant, Closure $callback): int
    {
        return app(TenantContext::class)->runAs($tenant, function () use ($callback): int {
            if (! Account::query()->exists()) {
                app(SeedDefaultChart::class)->execute();
                app(OpenFiscalYear::class)->execute(2026);
            }

            return $callback();
        });
    }
}
