<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Banking\ReconciliationSummary;
use App\Enums\ReconciliationStatus;
use App\Exceptions\ReconciliationNotLatest;
use App\Exceptions\ReconciliationOpen;
use App\Models\BankStatementLine;
use App\Models\Reconciliation;
use Illuminate\Support\Facades\DB;

/**
 * FR-6.7: reopen the latest finalised reconciliation so its lines can be
 * rematched. Owners only (ReconciliationPolicy). Only the latest, so the
 * chain of opening and closing balances is never broken, and only while no
 * other reconciliation of the account is in progress, since that one opened
 * at this one's closing balance. Unstamps the lines and moves
 * last_reconciled_on back.
 */
final readonly class UnlockReconciliation
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Reconciliation $reconciliation): Reconciliation
    {
        return DB::transaction(function () use ($reconciliation): Reconciliation {
            $bank = BankLock::lock($reconciliation->bank_account_id);
            $locked = Reconciliation::query()->lockForUpdate()->findOrFail($reconciliation->id);

            if (! $locked->isFinalised() || ReconciliationSummary::latestFinalised($bank->id)?->id !== $locked->id) {
                throw new ReconciliationNotLatest;
            }

            if (Reconciliation::query()->where('bank_account_id', $bank->id)->where('status', ReconciliationStatus::Open)->exists()) {
                throw new ReconciliationOpen('Delete the reconciliation in progress before unlocking this one.');
            }

            $before = $locked->auditSnapshot();

            $locked->forceFill(['status' => ReconciliationStatus::Open, 'finalised_at' => null, 'finalised_by' => null])->save();

            BankStatementLine::query()->where('reconciliation_id', $locked->id)->update(['reconciliation_id' => null]);

            $previous = Reconciliation::query()
                ->where('bank_account_id', $bank->id)
                ->where('status', ReconciliationStatus::Finalised)
                ->orderByDesc('statement_date')
                ->first();
            $bank->forceFill(['last_reconciled_on' => $previous?->statement_date])->save();

            $this->audit->record(AuditEvent::Unlocked, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
