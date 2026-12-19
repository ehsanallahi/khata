<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Exceptions\AccountHasPostings;
use App\Exceptions\InvalidAccountParent;
use App\Ledger\ChartTemplate;
use App\Models\Account;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;

/**
 * The FR-1 rules the account actions share. Callers hold row locks on the
 * accounts involved before asking, so the answers stay true until commit.
 */
final class AccountGuard
{
    public function hasPostedLines(Account $account): bool
    {
        return DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.tenant_id', $account->tenant_id)
            ->where('l.account_id', $account->id)
            ->where('e.status', 'posted')
            ->exists();
    }

    /**
     * Any line at all, draft or posted.
     */
    public function hasLines(Account $account): bool
    {
        return DB::table('journal_lines')
            ->where('tenant_id', $account->tenant_id)
            ->where('account_id', $account->id)
            ->exists();
    }

    public function hasChildren(Account $account): bool
    {
        return Account::query()->where('parent_id', $account->id)->exists();
    }

    public function hasActiveChildren(Account $account): bool
    {
        return Account::query()->where('parent_id', $account->id)->where('is_archived', false)->exists();
    }

    public function isSystem(Account $account): bool
    {
        return in_array($account->subtype, ChartTemplate::SYSTEM_SUBTYPES, true);
    }

    /**
     * FR-1.3: $parent may hold an account of $type. $self is the account
     * being re-parented, or null for a new one.
     *
     * @throws InvalidAccountParent
     * @throws AccountHasPostings
     */
    public function assertParentAllowed(Account $parent, AccountType $type, ?Account $self = null): void
    {
        if ($parent->is_archived) {
            throw new InvalidAccountParent('The parent account is archived.');
        }

        if ($parent->type !== $type) {
            throw new InvalidAccountParent('The parent account must be of the same type.');
        }

        if ($self !== null && $this->isSelfOrDescendant($parent, $self)) {
            throw new InvalidAccountParent('An account cannot sit under itself or one of its own sub-accounts.');
        }

        // A postable account that already carries posted lines cannot become
        // a header: its lines would sit on a parent (FR-1.3).
        if ($this->hasPostedLines($parent)) {
            throw new AccountHasPostings('The parent account has posted lines and cannot hold sub-accounts.');
        }
    }

    /**
     * Walk up from $candidate; meeting $self means $candidate is $self or
     * sits below it. The accounts_not_own_parent check stops a one-step
     * loop in the database; this stops the longer ones.
     */
    private function isSelfOrDescendant(Account $candidate, Account $self): bool
    {
        /** @var array<int, int|null> $parentOf */
        $parentOf = [];
        foreach (Account::query()->get(['id', 'parent_id']) as $account) {
            $parentOf[$account->id] = $account->parent_id;
        }

        $seen = [];

        for ($id = $candidate->id; $id !== null; $id = $parentOf[$id] ?? null) {
            if ($id === $self->id || isset($seen[$id])) {
                return true;
            }
            $seen[$id] = true;
        }

        return false;
    }
}
