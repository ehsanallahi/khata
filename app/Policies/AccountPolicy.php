<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantRole;
use App\Models\Account;
use App\Models\User;
use App\Tenancy\TenantContext;

/**
 * FR-8.4: owners and accountants maintain the chart; viewers read and
 * export. Which changes are allowed (type with postings, system accounts)
 * is a domain rule answered with 422, not an authorisation question.
 */
final readonly class AccountPolicy
{
    public function __construct(private TenantContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->role() !== null;
    }

    public function view(User $user, Account $account): bool
    {
        return $this->context->role() !== null;
    }

    public function create(User $user): bool
    {
        return $this->canWrite();
    }

    public function update(User $user, Account $account): bool
    {
        return $this->canWrite();
    }

    public function delete(User $user, Account $account): bool
    {
        return $this->canWrite();
    }

    private function canWrite(): bool
    {
        return in_array($this->context->role(), [TenantRole::Owner, TenantRole::Accountant], true);
    }
}
