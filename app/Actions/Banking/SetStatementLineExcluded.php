<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Enums\StatementLineStatus;
use App\Exceptions\StatementLineNotUnmatched;
use App\Exceptions\StatementLineReconciled;
use App\Models\BankStatementLine;
use Illuminate\Support\Facades\DB;

/**
 * Exclude a statement line that has no ledger counterpart and never will
 * (a bank's own correction pair, a duplicate the bank exported), or bring
 * it back. An excluded line counts as settled for finalising but not as
 * cleared, so excluding a real transaction leaves a difference.
 */
final readonly class SetStatementLineExcluded
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(BankStatementLine $line, bool $excluded): BankStatementLine
    {
        return DB::transaction(function () use ($line, $excluded): BankStatementLine {
            BankLock::lock($line->bank_account_id);
            $locked = BankStatementLine::query()->lockForUpdate()->findOrFail($line->id);

            if ($locked->isReconciled()) {
                throw new StatementLineReconciled;
            }

            $from = $excluded ? StatementLineStatus::Unmatched : StatementLineStatus::Excluded;
            if ($locked->status !== $from) {
                throw new StatementLineNotUnmatched($excluded
                    ? 'Only an unmatched statement line can be excluded.'
                    : 'The statement line is not excluded.');
            }

            $before = $locked->auditSnapshot();
            $locked->forceFill(['status' => $excluded ? StatementLineStatus::Excluded : StatementLineStatus::Unmatched])->save();

            $this->audit->record($excluded ? AuditEvent::Excluded : AuditEvent::Included, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
