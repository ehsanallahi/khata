<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;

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
     * @return array<string, Closure(Tenant): array{0: string, 1: string}>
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
        ];
    }

    private static function probeIn(Tenant $tenant): int
    {
        return app(TenantContext::class)->runAs(
            $tenant,
            fn (): int => Probe::query()->create(['label' => 'theirs'])->id,
        );
    }
}
