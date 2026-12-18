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
