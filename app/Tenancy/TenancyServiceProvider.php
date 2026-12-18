<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ForeignKeyDefinition;
use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        /*
         * Database-level tenant isolation (SRS §3, invariant 4).
         *
         * tenantScoped() adds tenant_id → tenants.id and a unique (tenant_id, id)
         * key. That unique key is what lets child tables reference this one by
         * (tenant_id, id) instead of id alone.
         *
         * tenantForeignId() adds a column plus a composite foreign key
         * (tenant_id, column) → parent(tenant_id, id). A row in tenant A that
         * points at a parent in tenant B has no matching key, so Postgres rejects
         * it — even if the global scope has a bug, or the write is raw SQL.
         */
        Blueprint::macro('tenantScoped', function (): void {
            /** @var Blueprint $this */
            $this->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $this->unique(['tenant_id', 'id']);
        });

        Blueprint::macro('tenantForeignId', function (string $column, string $parentTable, bool $nullable = false): ForeignKeyDefinition {
            /** @var Blueprint $this */
            $this->unsignedBigInteger($column)->nullable($nullable);
            $this->index(['tenant_id', $column]);

            return $this->foreign(['tenant_id', $column])
                ->references(['tenant_id', 'id'])
                ->on($parentTable)
                ->restrictOnDelete();
        });
    }
}
