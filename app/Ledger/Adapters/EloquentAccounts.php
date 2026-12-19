<?php

declare(strict_types=1);

namespace App\Ledger\Adapters;

use App\Models\Account;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Posting\Ports\Accounts;
use RaviStack\Ledger\Posting\Views\AccountView;

final class EloquentAccounts implements Accounts
{
    public function findMany(array $ids): array
    {
        // Key-share locks, held to commit: an account cannot be archived,
        // re-typed or given a child (those take FOR UPDATE) while a posting
        // that checked it is in flight. Key share does not conflict with the
        // balance projector's FOR NO KEY UPDATE, so concurrent postings to
        // one account do not deadlock.
        //
        // The view query below is a separate statement on purpose: under
        // READ COMMITTED it takes a fresh snapshot after any wait for the
        // lock, so it sees a child or archive committed in the meantime.
        Account::query()->whereKey($ids)->orderBy('id')->lock('for key share')->pluck('id');

        $accounts = Account::query()
            ->whereKey($ids)
            ->withExists('children')
            ->get(['id', 'is_postable', 'is_archived', 'currency']);

        $views = [];
        foreach ($accounts as $account) {
            $views[$account->id] = new AccountView(
                $account->id,
                // A parent is never postable, whatever its flag says (FR-1.3).
                postable: $account->is_postable && ! $account->getAttribute('children_exists'),
                archived: $account->is_archived,
                currency: $account->currency === null ? null : new Currency($account->currency),
            );
        }

        return $views;
    }
}
