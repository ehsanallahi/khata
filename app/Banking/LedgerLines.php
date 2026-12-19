<?php

declare(strict_types=1);

namespace App\Banking;

use App\Banking\Matching\Candidate;
use App\Models\BankAccount;
use App\Models\JournalLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The journal lines a bank account's statement lines can clear against
 * (FR-6.3): posted lines on the bank's ledger account, in its currency,
 * dated on or after reconcile_from, not already matched, and not part of a
 * reversed pair. An entry and its reversal never reach the bank, so neither
 * is offered; they net to zero and the cleared balance is unaffected.
 *
 * The same rules are checked by the bank_line_check_one() trigger.
 */
final class LedgerLines
{
    /**
     * @return Builder<JournalLine>
     */
    public static function eligible(BankAccount $bank, bool $unmatchedOnly = true): Builder
    {
        $query = self::base($bank)
            ->whereNull('je.reversed_entry_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('journal_entries as r')
                ->whereColumn('r.reversed_entry_id', 'je.id')->where('r.status', 'posted'));

        if ($bank->reconcile_from !== null) {
            $query->where('je.entry_date', '>=', $bank->reconcile_from->format('Y-m-d'));
        }

        if ($unmatchedOnly) {
            $query->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('bank_matches as m')
                ->whereColumn('m.journal_line_id', 'journal_lines.id')->whereNull('m.unmatched_at'));
        }

        return $query;
    }

    /**
     * Every posted line on the bank's ledger account in its currency,
     * whatever its matching state. Selects the columns candidates need.
     *
     * @return Builder<JournalLine>
     */
    public static function base(BankAccount $bank): Builder
    {
        return JournalLine::query()
            ->join('journal_entries as je', 'je.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $bank->account_id)
            ->where('journal_lines.currency', $bank->currency)
            ->where('je.status', 'posted')
            ->select([
                'journal_lines.id', 'journal_lines.journal_entry_id', 'journal_lines.memo',
                'journal_lines.debit_minor', 'journal_lines.credit_minor',
                'je.entry_number', 'je.entry_date', 'je.description', 'je.reference', 'je.source_type', 'je.source_id',
            ]);
    }

    public static function amount(JournalLine $line): int
    {
        return $line->debit_minor - $line->credit_minor;
    }

    public static function candidate(JournalLine $line): Candidate
    {
        return new Candidate(
            id: $line->id,
            date: self::date($line),
            amount: self::amount($line),
            text: self::text($line),
        );
    }

    public static function text(JournalLine $line): string
    {
        $attributes = $line->getAttributes();

        return trim(implode(' ', array_filter([
            $attributes['description'] ?? null,
            $attributes['reference'] ?? null,
            $line->memo,
        ], static fn ($part): bool => is_string($part) && $part !== '')));
    }

    public static function date(JournalLine $line): string
    {
        return substr((string) $line->getAttribute('entry_date'), 0, 10);
    }
}
