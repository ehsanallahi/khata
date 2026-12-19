<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\Account;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;

/**
 * FR-1.2: add an account to the chart, optionally under a parent of the
 * same type. Giving an account its first child turns it into a header: it
 * stops accepting postings, and it must not have any yet (FR-1.3).
 */
final readonly class CreateAccount
{
    public function __construct(
        private AccountGuard $guard,
        private AuditLogger $audit,
    ) {}

    public function execute(
        string $code,
        string $name,
        AccountType $type,
        ?int $parentId = null,
        ?string $subtype = null,
        ?string $currency = null,
        bool $isPostable = true,
    ): Account {
        return DB::transaction(function () use ($code, $name, $type, $parentId, $subtype, $currency, $isPostable): Account {
            if ($parentId !== null) {
                // FOR UPDATE conflicts with the key-share lock a posting takes
                // on its accounts, so a posting to the parent and the parent
                // gaining a child cannot both succeed.
                $parent = Account::query()->lockForUpdate()->findOrFail($parentId);
                $this->guard->assertParentAllowed($parent, $type);
            }

            $account = Account::query()->create([
                'parent_id' => $parentId,
                'code' => $code,
                'name' => $name,
                'type' => $type,
                'subtype' => $subtype,
                'currency' => $currency,
                'is_postable' => $isPostable,
                'is_archived' => false,
            ]);

            $this->audit->record(AuditEvent::Created, $account, null, $account->auditSnapshot());

            return $account;
        });
    }
}
