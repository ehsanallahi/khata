<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Tenancy\Exceptions\CrossTenantWrite;
use Illuminate\Database\Eloquent\Model;

/**
 * Stamps tenant_id on create and refuses to move a row between tenants.
 *
 * This is the application-level half of tenant isolation on write. The
 * database half is the composite foreign keys created by the
 * tenantScoped() / tenantForeignId() Blueprint macros.
 */
final class TenantOwnedObserver
{
    public function __construct(private readonly TenantContext $context) {}

    public function creating(Model $model): void
    {
        $current = $this->context->id();
        $given = $model->getAttribute('tenant_id');

        if ($given === null) {
            $model->setAttribute('tenant_id', $current);

            return;
        }

        if ((int) $given !== $current) {
            throw CrossTenantWrite::onCreate($model, (int) $given, $current);
        }
    }

    public function updating(Model $model): void
    {
        if ($model->isDirty('tenant_id')) {
            throw CrossTenantWrite::onReassign($model);
        }
    }
}
