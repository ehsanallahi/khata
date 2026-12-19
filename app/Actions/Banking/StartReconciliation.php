<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Banking\ReconciliationSummary;
use App\Enums\ReconciliationStatus;
use App\Exceptions\InvalidStatementDate;
use App\Exceptions\ReconciliationOpen;
use App\Models\BankAccount;
use App\Models\Reconciliation;
use App\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-6.6: begin reconciling a bank account up to a statement date, at the
 * statement's closing balance. It opens where the last finalised one
 * closed (or at the account's opening balance), fixed now; one may be in
 * progress per account.
 */
final readonly class StartReconciliation
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(BankAccount $bank, CarbonImmutable $statementDate, int $closingBalance): Reconciliation
    {
        return DB::transaction(function () use ($bank, $statementDate, $closingBalance): Reconciliation {
            $locked = BankLock::lock($bank->id);

            if (Reconciliation::query()->where('bank_account_id', $locked->id)->where('status', ReconciliationStatus::Open)->exists()) {
                throw new ReconciliationOpen;
            }

            self::checkDate($locked, $statementDate);

            $reconciliation = Reconciliation::query()->create([
                'bank_account_id' => $locked->id,
                'statement_date' => $statementDate->format('Y-m-d'),
                'opening_balance_minor' => ReconciliationSummary::nextOpening($locked),
                'closing_balance_minor' => $closingBalance,
                'status' => ReconciliationStatus::Open,
                'created_by' => Actor::id(),
            ]);
            $reconciliation->refresh();

            $this->audit->record(AuditEvent::Created, $reconciliation, null, $reconciliation->auditSnapshot());

            return $reconciliation;
        });
    }

    /**
     * After the last finalised statement date, and not before the account's
     * reconcile_from date.
     */
    public static function checkDate(BankAccount $bank, CarbonImmutable $statementDate): void
    {
        $latest = ReconciliationSummary::latestFinalised($bank->id);

        if ($latest !== null && $statementDate->lte($latest->statement_date)) {
            throw new InvalidStatementDate('The statement date must be after '.$latest->statement_date->format('Y-m-d').', the last reconciled date.');
        }

        if ($bank->reconcile_from !== null && $statementDate->lt($bank->reconcile_from)) {
            throw new InvalidStatementDate('The statement date must be on or after '.$bank->reconcile_from->format('Y-m-d').', when reconciliation starts for this account.');
        }
    }
}
