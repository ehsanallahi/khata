<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\SessionKeys;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * The authenticated user, the tenants they can switch to, and the one active
 * in this session. Returned by login, me and tenant switch.
 *
 * @property-read User $resource
 */
final class SessionResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'users';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $activeTenantId = $request->hasSession()
            ? $request->session()->get(SessionKeys::TENANT_ID)
            : null;

        $tenants = $this->resource->tenants()->orderBy('tenants.name')->get();

        return [
            'name' => $this->resource->name,
            'email' => $this->resource->email,
            'active_tenant_id' => is_int($activeTenantId) ? $activeTenantId : null,
            'tenants' => $tenants->map(fn (Tenant $tenant): array => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'base_currency' => $tenant->base_currency,
                'timezone' => $tenant->timezone,
                'role' => $this->roleOf($tenant),
            ])->all(),
        ];
    }

    private function roleOf(Tenant $tenant): string
    {
        /** @var Membership $membership */
        $membership = $tenant->getRelation('membership');

        return $membership->role->value;
    }
}
