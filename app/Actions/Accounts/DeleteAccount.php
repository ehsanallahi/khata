<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Exceptions\AccountHasChildren;
use App\Exceptions\AccountInUse;
use App\Exceptions\SystemAccountProtected;
use App\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * FR-1.2: only an account nothing refers to can be deleted. An account any
 * journal line names — draft or posted — is archived instead, which keeps it
 * in reports. The composite foreign keys refuse the delete regardless.
 */
final readonly class DeleteAccount
{
    public function __construct(
        private AccountGuard $guard,
        private AuditLogger $audit,
    ) {}

    public function execute(Account $account): void
    {
        DB::transaction(function () use ($account): void {
            $locked = Account::query()->lockForUpdate()->findOrFail($account->id);

            if ($this->guard->isSystem($locked)) {
                throw new SystemAccountProtected;
            }

            if ($this->guard->hasChildren($locked)) {
                throw new AccountHasChildren('Delete or move the sub-accounts first.');
            }

            if ($this->guard->hasLines($locked)) {
                throw new AccountInUse;
            }

            $this->audit->record(AuditEvent::Deleted, $locked, $locked->auditSnapshot(), null);
            $locked->delete();
        });
    }
}
