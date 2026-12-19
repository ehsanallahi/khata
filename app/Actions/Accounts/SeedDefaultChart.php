<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Audit\AuditLogger;
use App\Ledger\ChartTemplate;
use App\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * FR-1.1: seed the current tenant's chart of accounts from the template.
 */
final readonly class SeedDefaultChart
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(): void
    {
        DB::transaction(function (): void {
            $ids = [];
            $created = [];

            foreach (ChartTemplate::default() as $row) {
                $created[] = $account = Account::query()->create([
                    'parent_id' => $row['parent'] === null ? null : $ids[$row['parent']],
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'type' => $row['type'],
                    'subtype' => $row['subtype'],
                    'is_postable' => $row['postable'],
                ]);
                $ids[$row['code']] = $account->id;
            }

            $this->audit->recordCreatedMany($created);
        });
    }
}
