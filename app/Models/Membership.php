<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TenantRole;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A user's membership of a tenant (the tenant_user pivot).
 *
 * @property int $tenant_id
 * @property int $user_id
 * @property TenantRole $role
 */
final class Membership extends Pivot
{
    protected $table = 'tenant_user';

    protected function casts(): array
    {
        return [
            'role' => TenantRole::class,
        ];
    }
}
