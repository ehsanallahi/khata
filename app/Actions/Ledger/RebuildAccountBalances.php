<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Ledger\BalanceRebuilder;
use Illuminate\Support\Facades\DB;

final readonly class RebuildAccountBalances
{
    public function __construct(private BalanceRebuilder $rebuilder) {}

    public function execute(?int $tenantId = null): int
    {
        return DB::transaction(fn (): int => $this->rebuilder->rebuild($tenantId));
    }
}
