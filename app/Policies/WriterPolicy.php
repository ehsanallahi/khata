<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantRole;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-8.4 for sales, purchases and payments: every member reads, owners and
 * accountants write. Whether a document can be issued, voided or edited in
 * its current state is a domain rule (422 with a code), not authorisation.
 */
abstract class WriterPolicy
{
    public function __construct(protected readonly TenantContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->role() !== null;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->context->role() !== null;
    }

    public function create(User $user): bool
    {
        return $this->canWrite();
    }

    public function update(User $user, Model $model): bool
    {
        return $this->canWrite();
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->canWrite();
    }

    /** Issue, approve, void, send, allocate, reverse, attach: all writes. */
    public function post(User $user, Model $model): bool
    {
        return $this->canWrite();
    }

    protected function canWrite(): bool
    {
        return in_array($this->context->role(), [TenantRole::Owner, TenantRole::Accountant], true);
    }
}
