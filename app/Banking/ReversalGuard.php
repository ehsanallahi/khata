<?php

declare(strict_types=1);

namespace App\Banking;

use App\Exceptions\EntryMatched;
use App\Exceptions\EntryReconciled;
use App\Models\BankMatch;

/**
 * An entry with a bank line cleared against a statement cannot be reversed
 * (Phase 5 decision 5): the statement would show money the ledger no longer
 * has. Unmatch the line first, or unlock its reconciliation and then
 * unmatch. ReverseJournalEntry calls this, and every reversal (payments,
 * voided expenses, manual entries) goes through it. The
 * journal_entries_matched_reversal_guard trigger backs it up.
 */
final class ReversalGuard
{
    public static function check(int $entryId): void
    {
        $match = BankMatch::query()
            ->active()
            ->join('journal_lines as jl', 'jl.id', '=', 'bank_matches.journal_line_id')
            ->join('bank_statement_lines as bsl', 'bsl.id', '=', 'bank_matches.bank_statement_line_id')
            ->where('jl.journal_entry_id', $entryId)
            ->orderByRaw('bsl.reconciliation_id is null')
            ->first(['bsl.reconciliation_id']);

        if ($match === null) {
            return;
        }

        if ($match->getAttribute('reconciliation_id') !== null) {
            throw new EntryReconciled;
        }

        throw new EntryMatched;
    }
}
