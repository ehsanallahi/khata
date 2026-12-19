<?php

declare(strict_types=1);

namespace App\Banking;

use App\Enums\ReconciliationStatus;
use App\Enums\StatementLineStatus;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\Reconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The figures in the workspace header (FR-6.6), derived at read time:
 *
 *   cleared     the amounts of matched statement lines in scope. A matched
 *               line's matches sum exactly to its amount (a database
 *               check), so this is also the ledger amount cleared.
 *   difference  closing − opening − cleared. Finalising needs zero.
 *
 * And, as a warning only:
 *
 *   statement difference  closing − opening − every non-excluded line in
 *                         scope. Non-zero means lines are missing from the
 *                         import, or the closing balance is mistyped.
 *
 * In scope: for a finalised reconciliation, the lines stamped with it; for
 * an open one (or a proposed statement date), the account's unstamped lines
 * dated up to the statement date.
 */
final class ReconciliationSummary
{
    /**
     * The balance the next reconciliation opens at: the latest finalised
     * closing balance, else the bank account's opening balance.
     */
    public static function nextOpening(BankAccount $bank): int
    {
        $latest = self::latestFinalised($bank->id);

        return $latest === null ? $bank->opening_balance_minor : $latest->closing_balance_minor;
    }

    public static function latestFinalised(int $bankAccountId): ?Reconciliation
    {
        return Reconciliation::query()
            ->where('bank_account_id', $bankAccountId)
            ->where('status', ReconciliationStatus::Finalised)
            ->orderByDesc('statement_date')
            ->first();
    }

    /**
     * @return Builder<BankStatementLine>
     */
    public static function scope(BankAccount $bank, ?Reconciliation $reconciliation, CarbonImmutable $statementDate): Builder
    {
        if ($reconciliation?->status === ReconciliationStatus::Finalised) {
            return BankStatementLine::query()->where('reconciliation_id', $reconciliation->id);
        }

        return BankStatementLine::query()
            ->where('bank_account_id', $bank->id)
            ->whereNull('reconciliation_id')
            ->where('transaction_date', '<=', $statementDate->format('Y-m-d'));
    }

    /**
     * @return array{opening: int, closing: int|null, cleared: int, difference: int|null, statement_total: int, statement_difference: int|null, unmatched: int, excluded: int, matched: int}
     */
    public static function compute(BankAccount $bank, ?Reconciliation $reconciliation, CarbonImmutable $statementDate, ?int $closing, ?int $opening = null): array
    {
        $opening ??= $reconciliation->opening_balance_minor ?? self::nextOpening($bank);

        $rows = self::scope($bank, $reconciliation, $statementDate)
            ->toBase()
            ->selectRaw('status, count(*) as lines, coalesce(sum(amount_minor), 0) as total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $total = static fn (StatementLineStatus $s): int => (int) ($rows->get($s->value)->total ?? 0);
        $count = static fn (StatementLineStatus $s): int => (int) ($rows->get($s->value)->lines ?? 0);

        $cleared = $total(StatementLineStatus::Matched);
        $statementTotal = $cleared + $total(StatementLineStatus::Unmatched);

        return [
            'opening' => $opening,
            'closing' => $closing,
            'cleared' => $cleared,
            'difference' => $closing === null ? null : $closing - $opening - $cleared,
            'statement_total' => $statementTotal,
            'statement_difference' => $closing === null ? null : $closing - $opening - $statementTotal,
            'unmatched' => $count(StatementLineStatus::Unmatched),
            'excluded' => $count(StatementLineStatus::Excluded),
            'matched' => $count(StatementLineStatus::Matched),
        ];
    }

    /**
     * The ledger balance of the bank account up to a date, in its currency,
     * from the journal (informational: it includes uncleared lines).
     */
    public static function ledgerBalance(BankAccount $bank, CarbonImmutable $date): int
    {
        return (int) LedgerLines::base($bank)
            ->where('je.entry_date', '<=', $date->format('Y-m-d'))
            ->toBase()
            // select() replaces base()'s column list; selectRaw() would add to it.
            ->select(DB::raw('coalesce(sum(journal_lines.debit_minor - journal_lines.credit_minor), 0) as balance'))
            ->value('balance');
    }
}
