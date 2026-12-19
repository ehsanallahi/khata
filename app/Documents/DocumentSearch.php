<?php

declare(strict_types=1);

namespace App\Documents;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * List filters shared by document endpoints. The derived statuses (unpaid,
 * partial, paid, overdue) filter on the same arithmetic Settlement uses:
 * total less active allocations.
 */
final readonly class DocumentSearch
{
    public function __construct(private TenantContext $context) {}

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  array<string, mixed>  $filters  validated ListDocumentsRequest input
     * @param  array{date: string, party: string|null, posted: string, allocation: string|null, total: string, due?: string}  $columns
     * @return Builder<T>
     */
    public function apply(Builder $query, array $filters, array $columns): Builder
    {
        $table = $query->getModel()->getTable();
        $status = $filters['status'] ?? null;

        if (in_array($status, ['open', 'unpaid', 'partial', 'paid', 'overdue'], true) && $columns['allocation'] !== null) {
            $allocationColumn = "allocations.{$columns['allocation']}";
            $total = "{$table}.{$columns['total']}";
            // Correlated: the active allocated amount of the row being filtered.
            $allocated = fn (QueryBuilder $q): QueryBuilder => $q->from('allocations')
                ->selectRaw('coalesce(sum(amount_minor), 0)')
                ->whereColumn($allocationColumn, "{$table}.id")
                ->whereNull('allocations.reversed_at');

            $query->where("{$table}.status", $columns['posted']);

            match ($status) {
                // Anything still open: unpaid or partly paid (a credit note: unapplied credit).
                'open' => $query->where($total, '>', $allocated),
                // Nothing allocated: the allocated sum is zero.
                'unpaid' => $query->where($allocated, '=', 0),
                'partial' => $query->where($allocated, '>', 0)->where($total, '>', $allocated),
                'paid' => $query->where($total, '=', $allocated),
                // Only documents with a due date can be overdue (not credit notes).
                'overdue' => isset($columns['due'])
                    ? $query->where($total, '>', $allocated)->where("{$table}.{$columns['due']}", '<', $this->context->today()->format('Y-m-d'))
                    : $query->whereRaw('false'),
            };
        } elseif (is_string($status)) {
            $query->where("{$table}.status", $status);
        }

        if (isset($filters['party_id']) && $columns['party'] !== null) {
            $query->where("{$table}.{$columns['party']}", (int) $filters['party_id']);
        }

        if (isset($filters['from'])) {
            $query->where("{$table}.{$columns['date']}", '>=', $filters['from']);
        }

        if (isset($filters['to'])) {
            $query->where("{$table}.{$columns['date']}", '<=', $filters['to']);
        }

        if (isset($filters['q']) && is_string($filters['q']) && $filters['q'] !== '') {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn (Builder $q) => $q
                ->where("{$table}.number", 'ilike', $like)
                ->orWhere("{$table}.notes", 'ilike', $like));
        }

        $sort = is_string($filters['sort'] ?? null) ? $filters['sort'] : '-date';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = match (ltrim($sort, '-')) {
            'number' => 'number',
            'total' => $columns['total'],
            'due_date' => $columns['due'] ?? $columns['date'],
            default => $columns['date'],
        };

        return $query->orderBy("{$table}.{$column}", $direction)->orderBy("{$table}.id", $direction);
    }
}
