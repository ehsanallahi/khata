<?php

declare(strict_types=1);

namespace App\Ledger\Queries;

use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Builder;

/**
 * FR-2.4 journal filters, shared by the list and its CSV export so both
 * always show the same entries.
 *
 * Amounts are in base-currency minor units and match an entry's total
 * (the sum of its base debits, which equals the sum of its base credits).
 */
final class JournalSearch
{
    /**
     * @param  array{from?: ?string, to?: ?string, status?: ?string, source?: ?string, account?: ?int, q?: ?string, amount_min?: ?int, amount_max?: ?int, sort?: ?string}  $filters
     * @return Builder<JournalEntry>
     */
    public function query(array $filters): Builder
    {
        $sort = $filters['sort'] ?? null;
        $sort = $sort === null || $sort === '' ? '-entry_date' : $sort;
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $total = '(select coalesce(sum(jl.base_debit_minor), 0) from journal_lines jl where jl.journal_entry_id = journal_entries.id)';

        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $status = $filters['status'] ?? null;
        $source = $filters['source'] ?? null;
        $account = $filters['account'] ?? null;
        $term = $filters['q'] ?? null;
        $min = $filters['amount_min'] ?? null;
        $max = $filters['amount_max'] ?? null;

        return JournalEntry::query()
            ->when($from !== null, fn (Builder $q) => $q->where('entry_date', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->where('entry_date', '<=', $to))
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status))
            ->when($source !== null, fn (Builder $q) => $q->where('source_type', $source))
            ->when($account !== null, fn (Builder $q) => $q->whereHas('lines', fn (Builder $l) => $l->where('account_id', $account)))
            ->when($min !== null, fn (Builder $q) => $q->whereRaw("{$total} >= ?", [$min]))
            ->when($max !== null, fn (Builder $q) => $q->whereRaw("{$total} <= ?", [$max]))
            ->when($term !== null && $term !== '', function (Builder $q) use ($term): void {
                $like = '%'.addcslashes((string) $term, '%_\\').'%';

                $q->where(function (Builder $w) use ($like, $term): void {
                    $w->whereLike('description', $like)
                        ->orWhereLike('reference', $like)
                        ->orWhereHas('lines', fn (Builder $l) => $l->whereLike('memo', $like));

                    if (ctype_digit((string) $term) && strlen((string) $term) <= 18) {
                        $w->orWhere('entry_number', (int) $term);
                    }
                });
            })
            ->orderBy(ltrim($sort, '-'), $direction)
            ->orderBy('id', $direction);
    }
}
