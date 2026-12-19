<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Enums\StatementLineStatus;
use App\Exceptions\StatementLineNotMatched;
use App\Exceptions\StatementLineReconciled;
use App\Models\BankMatch;
use App\Models\BankStatementLine;
use App\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-6.4: undo a match. The matches are marked unmatched, not deleted, and
 * the journal lines become candidates again. An entry the match created
 * (a fee, a rule's entry) is not reversed: it is a real posting, and
 * reversing it is a separate, deliberate act. Refused inside a finalised
 * reconciliation (FR-6.7).
 */
final readonly class UnmatchStatementLine
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(BankStatementLine $line): BankStatementLine
    {
        return DB::transaction(function () use ($line): BankStatementLine {
            BankLock::lock($line->bank_account_id);
            $locked = BankStatementLine::query()->lockForUpdate()->findOrFail($line->id);

            if ($locked->isReconciled()) {
                throw new StatementLineReconciled;
            }
            if ($locked->status !== StatementLineStatus::Matched) {
                throw new StatementLineNotMatched;
            }

            $before = $locked->auditSnapshot();

            DB::statement('set constraints bank_statement_lines_consistent, bank_matches_consistent deferred');

            BankMatch::query()->active()->where('bank_statement_line_id', $locked->id)
                ->update(['unmatched_at' => CarbonImmutable::now(), 'unmatched_by' => Actor::id()]);

            $locked->forceFill(['status' => StatementLineStatus::Unmatched])->save();

            DB::statement('set constraints bank_statement_lines_consistent, bank_matches_consistent immediate');

            $this->audit->record(AuditEvent::Unmatched, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
