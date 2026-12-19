<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Banking\ReconciliationSummary;
use App\Enums\ReconciliationStatus;
use App\Exceptions\ReconciliationFinalised;
use App\Exceptions\ReconciliationIncomplete;
use App\Exceptions\ReconciliationNotBalanced;
use App\Models\BankStatementLine;
use App\Models\Reconciliation;
use App\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-6.6, FR-6.7: finalise when every statement line up to the statement
 * date is matched or excluded and the difference is zero. Stamps those
 * lines, which freezes them and their matches, and sets the account's
 * last_reconciled_on. The reconciliations_finalised_balanced trigger
 * re-checks all of it at commit.
 */
final readonly class FinaliseReconciliation
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Reconciliation $reconciliation): Reconciliation
    {
        return DB::transaction(function () use ($reconciliation): Reconciliation {
            $bank = BankLock::lock($reconciliation->bank_account_id);
            $locked = Reconciliation::query()->lockForUpdate()->findOrFail($reconciliation->id);

            if ($locked->isFinalised()) {
                throw new ReconciliationFinalised;
            }

            $summary = ReconciliationSummary::compute($bank, $locked, $locked->statement_date, $locked->closing_balance_minor);

            if ($summary['unmatched'] > 0) {
                throw new ReconciliationIncomplete("{$summary['unmatched']} statement lines up to the statement date are neither matched nor excluded.");
            }
            if ($summary['difference'] !== 0) {
                throw new ReconciliationNotBalanced;
            }

            $before = $locked->auditSnapshot();

            BankStatementLine::query()
                ->where('bank_account_id', $bank->id)
                ->whereNull('reconciliation_id')
                ->where('transaction_date', '<=', $locked->statement_date->format('Y-m-d'))
                ->update(['reconciliation_id' => $locked->id]);

            $locked->forceFill([
                'status' => ReconciliationStatus::Finalised,
                'finalised_at' => CarbonImmutable::now(),
                'finalised_by' => Actor::id(),
            ])->save();

            $bank->forceFill(['last_reconciled_on' => $locked->statement_date])->save();

            $this->audit->record(AuditEvent::Finalised, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
