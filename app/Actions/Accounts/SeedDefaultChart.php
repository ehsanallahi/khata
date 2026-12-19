<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Audit\AuditLogger;
use App\Ledger\ChartTemplate;
use App\Models\Account;
use App\Models\BankAccount;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * FR-1.1: seed the current tenant's chart of accounts from the template.
 */
final readonly class SeedDefaultChart
{
    public function __construct(
        private AuditLogger $audit,
        private TenantContext $context,
    ) {}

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

            // Payments and expenses move money through bank accounts; give the
            // chart's cash and bank accounts one each.
            $currency = $this->context->tenant()->base_currency;
            foreach ($created as $account) {
                if (in_array($account->subtype, ['cash', 'bank'], true)) {
                    $created[] = BankAccount::query()->create([
                        'name' => $account->name,
                        'account_id' => $account->id,
                        'currency' => $currency,
                    ]);
                }
            }

            $this->audit->recordCreatedMany($created);
        });
    }
}
