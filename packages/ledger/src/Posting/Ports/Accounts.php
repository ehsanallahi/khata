<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Posting\Ports;

use RaviStack\Ledger\Posting\Views\AccountView;

interface Accounts
{
    /**
     * @param  list<int>  $ids
     * @return array<int, AccountView> keyed by account id; unknown ids are absent
     */
    public function findMany(array $ids): array;
}
