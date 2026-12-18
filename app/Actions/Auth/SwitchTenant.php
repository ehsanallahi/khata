<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Exceptions\NotATenantMember;
use App\Tenancy\SessionKeys;
use Illuminate\Contracts\Session\Session;

/**
 * Changes the session's active tenant to one the user belongs to.
 */
final class SwitchTenant
{
    public function execute(Session $session, User $user, int $tenantId): Tenant
    {
        $tenant = $user->membershipOf($tenantId) ?? throw new NotATenantMember;

        $session->put(SessionKeys::TENANT_ID, $tenant->id);

        return $tenant;
    }
}
