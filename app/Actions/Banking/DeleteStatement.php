<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Enums\StatementLineStatus;
use App\Exceptions\StatementInUse;
use App\Models\BankMatch;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use Illuminate\Support\Facades\DB;

/**
 * Undo an import made with the wrong mapping. Only while none of its lines
 * has ever been matched, excluded or reconciled; after that the lines are
 * part of the record. Not a transaction in the ledger sense: nothing posted
 * refers to a line that was never matched.
 */
final readonly class DeleteStatement
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(BankStatement $statement): void
    {
        DB::transaction(function () use ($statement): void {
            BankLock::lock($statement->bank_account_id);
            $locked = BankStatement::query()->findOrFail($statement->id);

            $lines = BankStatementLine::query()->where('bank_statement_id', $locked->id);

            $used = (clone $lines)->where(fn ($q) => $q->where('status', '<>', StatementLineStatus::Unmatched)->orWhereNotNull('reconciliation_id'))->exists()
                || BankMatch::query()->whereIn('bank_statement_line_id', (clone $lines)->select('id'))->exists();

            if ($used) {
                throw new StatementInUse;
            }

            $before = $locked->auditSnapshot();
            $lines->delete();
            $locked->delete();

            $this->audit->record(AuditEvent::Deleted, $locked, $before, null);
        });
    }
}
