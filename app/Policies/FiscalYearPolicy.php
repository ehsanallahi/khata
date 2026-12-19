<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantRole;
use App\Models\FiscalYear;
use App\Models\User;
use App\Tenancy\TenantContext;

/**
 * FR-8.2, FR-8.4: year-end close is permanent, so only an owner may run it.
 */
final readonly class FiscalYearPolicy
{
    public function __construct(private TenantContext $context) {}

    public function close(User $user, FiscalYear $year): bool
    {
        return $this->context->role() === TenantRole::Owner;
    }
}
