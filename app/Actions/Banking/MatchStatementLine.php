<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Banking\LedgerLines;
use App\Banking\LineEntryPoster;
use App\Enums\StatementLineStatus;
use App\Exceptions\InvalidMatch;
use App\Exceptions\JournalLineAlreadyMatched;
use App\Exceptions\MatchAmountMismatch;
use App\Exceptions\StatementLineNotUnmatched;
use App\Exceptions\StatementLineReconciled;
use App\Models\BankMatch;
use App\Models\BankRule;
use App\Models\BankStatementLine;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Journal\SourceRef;

/**
 * FR-6.4: clear a statement line against journal lines on the bank's ledger
 * account: one (a confirmed suggestion or a manual match), several
 * (many-to-one), or several plus a new entry for the rest (a split: a
 * receipt less a bank fee, say). With no journal lines and a remainder, it
 * creates an entry for the whole line (create-entry, and confirming a bank
 * rule's proposal, FR-6.5).
 *
 * The matched amounts must equal the line exactly; there is no tolerance.
 * Matching posts nothing; only the remainder entry does.
 */
final readonly class MatchStatementLine
{
    public const int MAX_LINES = 20;

    public function __construct(
        private LineEntryPoster $entries,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  list<int>  $journalLineIds
     * @param  array{account_id: int, description?: string|null, fx_rate?: string|null, rule_id?: int|null}|null  $remainder
     */
    public function execute(BankStatementLine $line, array $journalLineIds, ?array $remainder = null): BankStatementLine
    {
        return DB::transaction(function () use ($line, $journalLineIds, $remainder): BankStatementLine {
            $bank = BankLock::lock($line->bank_account_id);
            $locked = BankStatementLine::query()->lockForUpdate()->findOrFail($line->id);

            if ($locked->isReconciled()) {
                throw new StatementLineReconciled;
            }
            if ($locked->status !== StatementLineStatus::Unmatched) {
                throw new StatementLineNotUnmatched;
            }

            $ids = array_values(array_unique($journalLineIds));
            if (($ids === [] && $remainder === null) || count($ids) > self::MAX_LINES) {
                throw new InvalidMatch('Choose between one and '.self::MAX_LINES.' journal lines, or an account for a new entry.');
            }

            $journalLines = $ids === [] ? collect() : LedgerLines::eligible($bank)->whereIn('journal_lines.id', $ids)->get();

            if ($journalLines->count() !== count($ids)) {
                $taken = BankMatch::query()->active()->whereIn('journal_line_id', $ids)->exists();

                throw $taken ? new JournalLineAlreadyMatched : new InvalidMatch;
            }

            $matched = (int) $journalLines->sum(static fn ($journalLine): int => LedgerLines::amount($journalLine));
            $rest = $locked->amount_minor - $matched;

            if ($remainder !== null) {
                if ($rest === 0) {
                    throw new MatchAmountMismatch('The journal lines already add up to the statement line; there is nothing left for a new entry.');
                }

                $rule = isset($remainder['rule_id']) ? BankRule::query()->findOrFail($remainder['rule_id']) : null;
                if ($rule !== null && $rule->bank_account_id !== null && $rule->bank_account_id !== $bank->id) {
                    throw new InvalidMatch('That bank rule belongs to another bank account.');
                }
                $description = trim((string) ($remainder['description'] ?? '')) ?: ($rule?->set_description ?: $locked->description);

                $ids[] = $this->entries->post(
                    $bank,
                    $locked,
                    $rest,
                    $remainder['account_id'],
                    $description === '' ? 'Bank statement line' : $description,
                    $remainder['fx_rate'] ?? null,
                    $rule === null ? new SourceRef('bank_statement_line', $locked->id) : new SourceRef('bank_rule', $rule->id),
                )->id;
            } elseif ($rest !== 0) {
                throw new MatchAmountMismatch;
            }

            $before = $locked->auditSnapshot();

            // Defer the line/match consistency triggers across the two writes so
            // RefreshDatabase tests (which run with ALL CONSTRAINTS IMMEDIATE) can
            // still execute them as a single atomic unit, then re-enable immediately
            // so the database check runs before leaving the action.
            DB::statement('set constraints bank_statement_lines_consistent, bank_matches_consistent deferred');

            foreach ($ids as $journalLineId) {
                BankMatch::query()->create([
                    'bank_statement_line_id' => $locked->id,
                    'journal_line_id' => $journalLineId,
                    'created_by' => Actor::id(),
                ]);
            }

            $locked->forceFill(['status' => StatementLineStatus::Matched])->save();

            DB::statement('set constraints bank_statement_lines_consistent, bank_matches_consistent immediate');

            $this->audit->record(AuditEvent::Matched, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
