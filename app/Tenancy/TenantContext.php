<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Tenancy\Exceptions\MissingTenantContext;
use Carbon\CarbonImmutable;

/**
 * The tenant the current request (or console job) is acting for.
 *
 * Registered as a scoped singleton, so it is reset between requests and
 * between queued jobs. It is populated only by the ResolveTenant middleware
 * (from the session) or by runAs() — never from a request parameter.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    private ?TenantRole $role = null;

    public function set(Tenant $tenant, ?TenantRole $role = null): void
    {
        $this->tenant = $tenant;
        $this->role = $role;
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->role = null;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    /**
     * @throws MissingTenantContext when no tenant is set — tenant-owned data
     *                              is never read or written without one.
     */
    public function tenant(): Tenant
    {
        return $this->tenant ?? throw new MissingTenantContext;
    }

    public function id(): int
    {
        return $this->tenant()->id;
    }

    /**
     * Today's date where the tenant is (§2: the tenant timezone applies at
     * the edge). The default "as of" and entry date for the tenant's users.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->tenant()->timezone)->startOfDay();
    }

    /**
     * The acting user's role in the current tenant; null in console context.
     */
    public function role(): ?TenantRole
    {
        return $this->role;
    }

    /**
     * Run a callback as the given tenant, restoring the previous context after.
     * For console commands, seeders and queued jobs.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(Tenant $tenant, callable $callback): mixed
    {
        $previousTenant = $this->tenant;
        $previousRole = $this->role;

        $this->set($tenant);

        try {
            return $callback();
        } finally {
            $this->tenant = $previousTenant;
            $this->role = $previousRole;
        }
    }
}
