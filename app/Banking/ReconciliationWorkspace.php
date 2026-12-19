<?php

declare(strict_types=1);

namespace App\Banking;

use App\Enums\ReconciliationStatus;
use App\Enums\StatementLineStatus;
use App\Models\BankAccount;
use App\Models\BankRule;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\JournalLine;
use App\Models\Reconciliation;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything the reconciliation workspace shows (FR-6.3 to FR-6.6, SRS §8):
 * the reconciliation in progress (or the figures to start one), the header
 * balances, every statement line not yet reconciled with its matches and
 * any bank rule proposal, and the unmatched journal lines it could clear
 * against. Ranking happens in the SPA (a port of MatchRanker) so selecting
 * a line costs no round trip; /suggestions serves the same ranking.
 */
final readonly class ReconciliationWorkspace
{
    public const int MAX_ROWS = 2000;

    public function __construct(private TenantContext $context) {}

    /**
     * @return array{
     *     bank: BankAccount,
     *     reconciliation: Reconciliation|null,
     *     statement_date: CarbonImmutable,
     *     summary: array<string, int|null>,
     *     lines: Collection<int, BankStatementLine>,
     *     proposals: array<int, BankRule>,
     *     candidates: Collection<int, JournalLine>,
     *     matched: Collection<int, JournalLine>,
     *     truncated: array{lines: bool, candidates: bool}
     * }
     */
    public function build(BankAccount $bank, ?BankStatement $statement): array
    {
        $reconciliation = Reconciliation::query()
            ->where('bank_account_id', $bank->id)
            ->where('status', ReconciliationStatus::Open)
            ->first();

        [$statementDate, $closing] = $reconciliation !== null
            ? [$reconciliation->statement_date, $reconciliation->closing_balance_minor]
            : $this->defaults($bank, $statement);

        $summary = ReconciliationSummary::compute($bank, $reconciliation, $statementDate, $closing);
        $summary['ledger_balance'] = ReconciliationSummary::ledgerBalance($bank, $statementDate);

        $lines = BankStatementLine::query()
            ->where('bank_account_id', $bank->id)
            ->whereNull('reconciliation_id')
            ->with('activeMatches')
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->limit(self::MAX_ROWS + 1)
            ->get();

        $candidates = LedgerLines::eligible($bank)
            ->orderBy('je.entry_date')
            ->orderBy('journal_lines.id')
            ->limit(self::MAX_ROWS + 1)
            ->get();

        $truncated = ['lines' => $lines->count() > self::MAX_ROWS, 'candidates' => $candidates->count() > self::MAX_ROWS];
        $lines = $lines->take(self::MAX_ROWS);
        $candidates = $candidates->take(self::MAX_ROWS);

        $matchedIds = $lines->flatMap(static fn (BankStatementLine $line) => $line->activeMatches->pluck('journal_line_id'))->all();
        $matched = $matchedIds === []
            ? new Collection
            : LedgerLines::base($bank)->whereIn('journal_lines.id', $matchedIds)->get()->keyBy('id');

        $rules = new RuleBook($bank->id);
        $proposals = [];
        foreach ($lines as $line) {
            if ($line->status === StatementLineStatus::Unmatched && ($rule = $rules->first($line)) !== null) {
                $proposals[$line->id] = $rule->loadMissing('targetAccount');
            }
        }

        return [
            'bank' => $bank,
            'reconciliation' => $reconciliation,
            'statement_date' => $statementDate,
            'summary' => $summary,
            'lines' => $lines->values(),
            'proposals' => $proposals,
            'candidates' => $candidates->values(),
            'matched' => $matched,
            'truncated' => $truncated,
        ];
    }

    /**
     * The statement date and closing balance to offer when nothing is in
     * progress: from the statement asked for, else the latest statement
     * that ends after the last reconciled date, else today with no closing
     * balance.
     *
     * @return array{0: CarbonImmutable, 1: int|null}
     */
    private function defaults(BankAccount $bank, ?BankStatement $statement): array
    {
        $statement ??= BankStatement::query()
            ->where('bank_account_id', $bank->id)
            ->when($bank->last_reconciled_on !== null, fn ($q) => $q->where('period_end', '>', $bank->last_reconciled_on?->format('Y-m-d')))
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->first();

        return $statement === null
            ? [$this->context->today(), null]
            : [$statement->period_end, $statement->closing_balance_minor];
    }
}
