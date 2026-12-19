<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantRole;
use App\Models\Period;
use App\Models\User;
use App\Tenancy\TenantContext;

/**
 * FR-8.1 and FR-8.4. Owners and accountants close a period at month end.
 * Reopening undoes a close, so only an owner may do it. Locking is
 * permanent and the SRS keeps it from accountants.
 */
final readonly class PeriodPolicy
{
    public function __construct(private TenantContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->role() !== null;
    }

    public function close(User $user, Period $period): bool
    {
        return in_array($this->context->role(), [TenantRole::Owner, TenantRole::Accountant], true);
    }

    /** Revaluation posts entries, so it follows the posting roles. */
    public function revalue(User $user, Period $period): bool
    {
        return in_array($this->context->role(), [TenantRole::Owner, TenantRole::Accountant], true);
    }

    public function reopen(User $user, Period $period): bool
    {
        return $this->context->role() === TenantRole::Owner;
    }

    public function lock(User $user, Period $period): bool
    {
        return $this->context->role() === TenantRole::Owner;
    }
}
