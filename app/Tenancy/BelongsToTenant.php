<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks an Eloquent model as tenant-owned.
 *
 * Its table must be created with $table->tenantScoped() so the database
 * enforces what this trait enforces in PHP.
 *
 * @property int $tenant_id
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        // Registered as model events rather than static::observe(), which
        // Laravel forbids while the model is still booting.
        static::creating(fn (self $model) => app(TenantOwnedObserver::class)->creating($model));
        static::updating(fn (self $model) => app(TenantOwnedObserver::class)->updating($model));
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
