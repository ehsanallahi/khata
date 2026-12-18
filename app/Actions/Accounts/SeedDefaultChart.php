<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Ledger\ChartTemplate;
use App\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * FR-1.1: seed the current tenant's chart of accounts from the template.
 */
final class SeedDefaultChart
{
    public function execute(): void
    {
        DB::transaction(function (): void {
            $ids = [];

            foreach (ChartTemplate::default() as $row) {
                $ids[$row['code']] = Account::query()->create([
                    'parent_id' => $row['parent'] === null ? null : $ids[$row['parent']],
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'type' => $row['type'],
                    'subtype' => $row['subtype'],
                    'is_postable' => $row['postable'],
                ])->id;
            }
        });
    }
}
