<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantRole;
use App\Models\Reconciliation;
use App\Models\User;

/**
 * FR-8.4: accountants reconcile, including finalising. Unlocking undoes a
 * finalised reconciliation, so like reopening a period it is for owners.
 */
final class ReconciliationPolicy extends WriterPolicy
{
    public function unlock(User $user, Reconciliation $reconciliation): bool
    {
        return $this->context->role() === TenantRole::Owner;
    }
}
