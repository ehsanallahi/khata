<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Exceptions\ReconciliationFinalised;
use App\Models\Reconciliation;
use Illuminate\Support\Facades\DB;

/**
 * Abandon a reconciliation in progress. Nothing is lost: matches belong to
 * statement lines, not to the reconciliation, and an open reconciliation
 * has stamped no lines.
 */
final readonly class DeleteReconciliation
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Reconciliation $reconciliation): void
    {
        DB::transaction(function () use ($reconciliation): void {
            BankLock::lock($reconciliation->bank_account_id);
            $locked = Reconciliation::query()->lockForUpdate()->findOrFail($reconciliation->id);

            if ($locked->isFinalised()) {
                throw new ReconciliationFinalised;
            }

            $before = $locked->auditSnapshot();
            $locked->delete();

            $this->audit->record(AuditEvent::Deleted, $locked, $before, null);
        });
    }
}
