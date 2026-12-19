<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Exceptions\ReconciliationFinalised;
use App\Models\Reconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Correct an open reconciliation's statement date or closing balance. */
final readonly class UpdateReconciliation
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Reconciliation $reconciliation, ?CarbonImmutable $statementDate, ?int $closingBalance): Reconciliation
    {
        return DB::transaction(function () use ($reconciliation, $statementDate, $closingBalance): Reconciliation {
            $bank = BankLock::lock($reconciliation->bank_account_id);
            $locked = Reconciliation::query()->lockForUpdate()->findOrFail($reconciliation->id);

            if ($locked->isFinalised()) {
                throw new ReconciliationFinalised;
            }

            $before = $locked->auditSnapshot();

            if ($statementDate !== null) {
                StartReconciliation::checkDate($bank, $statementDate);
                $locked->statement_date = $statementDate;
            }
            if ($closingBalance !== null) {
                $locked->closing_balance_minor = $closingBalance;
            }

            if ($locked->isDirty()) {
                $locked->save();
                $this->audit->record(AuditEvent::Updated, $locked, $before, $locked->auditSnapshot());
            }

            return $locked;
        });
    }
}
