<?php

declare(strict_types=1);

namespace App\Tenancy\Exceptions;

use LogicException;

/**
 * A tenant-owned model was read or written with no tenant in context.
 *
 * This is a programming error, not a user error: a route is missing the
 * tenant middleware, or console code forgot TenantContext->runAs().
 */
final class MissingTenantContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('No tenant in context. Tenant-owned data requires the tenant middleware or TenantContext->runAs().');
    }
}
