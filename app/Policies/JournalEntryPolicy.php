<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantRole;
use App\Models\JournalEntry;
use App\Models\User;
use App\Tenancy\TenantContext;

/**
 * FR-8.4: owners and accountants post and reverse; viewers read only.
 *
 * Whether an entry is a draft is not an authorisation question — editing a
 * posted entry is a domain rule violation (422 entry_not_draft), not a 403.
 */
final readonly class JournalEntryPolicy
{
    public function __construct(private TenantContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->role() !== null;
    }

    public function view(User $user, JournalEntry $entry): bool
    {
        return $this->context->role() !== null;
    }

    public function create(User $user): bool
    {
        return $this->canWrite();
    }

    public function update(User $user, JournalEntry $entry): bool
    {
        return $this->canWrite();
    }

    public function delete(User $user, JournalEntry $entry): bool
    {
        return $this->canWrite();
    }

    public function post(User $user, JournalEntry $entry): bool
    {
        return $this->canWrite();
    }

    public function reverse(User $user, JournalEntry $entry): bool
    {
        return $this->canWrite();
    }

    private function canWrite(): bool
    {
        return in_array($this->context->role(), [TenantRole::Owner, TenantRole::Accountant], true);
    }
}
