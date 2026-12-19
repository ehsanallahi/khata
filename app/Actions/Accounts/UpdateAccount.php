<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Exceptions\AccountHasActiveChildren;
use App\Exceptions\AccountHasChildren;
use App\Exceptions\AccountHasPostings;
use App\Exceptions\InvalidAccountParent;
use App\Exceptions\SystemAccountProtected;
use App\Ledger\ChartTemplate;
use App\Models\Account;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;

/**
 * FR-1.2 to FR-1.4: rename, recode, re-parent, archive or restore an
 * account, and change its type or currency while it has no posted lines.
 * Only the keys present in $changes are touched.
 */
final readonly class UpdateAccount
{
    public function __construct(
        private AccountGuard $guard,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{code?: string, name?: string, type?: AccountType, subtype?: string|null, parent_id?: int|null, currency?: string|null, is_postable?: bool, is_archived?: bool}  $changes
     */
    public function execute(Account $account, array $changes): Account
    {
        return DB::transaction(function () use ($account, $changes): Account {
            $locked = Account::query()->lockForUpdate()->findOrFail($account->id);
            $before = $locked->auditSnapshot();

            $locked->fill($changes);

            if (! $locked->isDirty()) {
                return $locked;
            }

            $this->assertAllowed($locked);

            $archiving = $locked->isDirty('is_archived');
            $locked->save();

            $event = match (true) {
                $archiving && $locked->is_archived => AuditEvent::Archived,
                $archiving => AuditEvent::Restored,
                default => AuditEvent::Updated,
            };
            $this->audit->record($event, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }

    private function assertAllowed(Account $account): void
    {
        /** @var AccountType $type */
        $type = $account->type;

        $wasSystem = in_array($account->getOriginal('subtype'), ChartTemplate::SYSTEM_SUBTYPES, true);

        if ($wasSystem && ($account->isDirty('type') || $account->isDirty('subtype') || ($account->isDirty('is_archived') && $account->is_archived))) {
            throw new SystemAccountProtected;
        }

        if ($account->isDirty('type')) {
            // FR-1.4. The accounts_guard_type trigger refuses this too.
            if ($this->guard->hasPostedLines($account)) {
                throw new AccountHasPostings('The account has posted lines, so its type cannot change.');
            }
            if ($this->guard->hasChildren($account)) {
                throw new AccountHasChildren('Sub-accounts share their parent\'s type; move them first.');
            }
        }

        // An account's currency restricts which lines it accepts. Changing it
        // under existing lines would leave them in a currency it now refuses.
        if ($account->isDirty('currency') && $this->guard->hasPostedLines($account)) {
            throw new AccountHasPostings('The account has posted lines, so its currency cannot change.');
        }

        if ($account->isDirty('parent_id') || $account->isDirty('type')) {
            $parentId = $account->parent_id;

            if ($parentId !== null) {
                $parent = Account::query()->lockForUpdate()->findOrFail($parentId);
                $this->guard->assertParentAllowed($parent, $type, $account);
            }
        }

        if ($account->isDirty('is_archived')) {
            if ($account->is_archived && $this->guard->hasActiveChildren($account)) {
                throw new AccountHasActiveChildren;
            }

            $parentId = $account->parent_id;
            if (! $account->is_archived && $parentId !== null && Account::query()->whereKey($parentId)->value('is_archived') === true) {
                throw new InvalidAccountParent('Restore the parent account first.');
            }
        }
    }
}
