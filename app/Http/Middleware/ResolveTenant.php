<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Models\User;
use App\Tenancy\Exceptions\NoActiveTenant;
use App\Tenancy\SessionKeys;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the TenantContext from the session (SRS §7: tenant resolved from the
 * session, never from a request parameter).
 *
 * Membership is re-checked on every request, so revoking a user's membership
 * takes effect immediately rather than at their next login.
 */
final class ResolveTenant
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenantId = $request->session()->get(SessionKeys::TENANT_ID);

        if (! $user instanceof User || ! is_int($tenantId)) {
            throw new NoActiveTenant;
        }

        $tenant = $user->membershipOf($tenantId);

        if ($tenant === null) {
            $request->session()->forget(SessionKeys::TENANT_ID);

            throw new NoActiveTenant;
        }

        /** @var Membership $membership */
        $membership = $tenant->getRelation('membership');

        $this->context->set($tenant, $membership->role);

        return $next($request);
    }
}
