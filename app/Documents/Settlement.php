<?php

declare(strict_types=1);

namespace App\Documents;

use App\Models\Allocation;
use App\Models\Bill;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Payment;

/**
 * What is still open on a document, derived from active allocations at read
 * time. There is no paid-amount column to fall out of step (CLAUDE.md "the
 * one rule"); this is the only place the arithmetic lives.
 */
final class Settlement
{
    /** Still owed on an invoice or bill. */
    public static function open(Invoice|Bill $target): int
    {
        return $target->total_minor - self::allocated(self::column($target), [$target->id])[$target->id];
    }

    /** Not yet applied from a payment or credit note: the party's credit. */
    public static function unallocated(Payment|CreditNote $source): int
    {
        $amount = $source instanceof Payment ? $source->amount_minor : $source->total_minor;

        return $amount - self::allocated(self::column($source), [$source->id])[$source->id];
    }

    /**
     * Sum of active allocation amounts per document id, zero for none. One
     * query for a whole page of documents.
     *
     * @param  'invoice_id'|'bill_id'|'payment_id'|'credit_note_id'  $column
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public static function allocated(string $column, array $ids): array
    {
        return self::sum($column, $ids, 'amount_minor');
    }

    /**
     * Sum of a base column over active allocations of one document.
     *
     * @param  'target_base_minor'|'source_base_minor'  $baseColumn
     */
    public static function allocatedBase(Invoice|Bill|Payment|CreditNote $document, string $baseColumn): int
    {
        return self::sum(self::column($document), [$document->id], $baseColumn)[$document->id];
    }

    /**
     * @return 'invoice_id'|'bill_id'|'payment_id'|'credit_note_id'
     */
    public static function column(Invoice|Bill|Payment|CreditNote $document): string
    {
        return match (true) {
            $document instanceof Invoice => 'invoice_id',
            $document instanceof Bill => 'bill_id',
            $document instanceof Payment => 'payment_id',
            $document instanceof CreditNote => 'credit_note_id',
        };
    }

    /**
     * @param  list<int>  $ids
     * @param  'amount_minor'|'target_base_minor'|'source_base_minor'  $value
     * @return array<int, int>
     */
    private static function sum(string $column, array $ids, string $value): array
    {
        $sums = array_fill_keys($ids, 0);

        if ($ids === []) {
            return $sums;
        }

        $rows = Allocation::query()
            ->active()
            ->whereIn($column, $ids)
            ->groupBy($column)
            ->addSelect(["{$column} as document_id"])
            ->selectRaw(match ($value) {
                'amount_minor' => 'sum(amount_minor) as total',
                'target_base_minor' => 'sum(target_base_minor) as total',
                'source_base_minor' => 'sum(source_base_minor) as total',
            })
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $sums[(int) $row->document_id] = (int) $row->total;
        }

        return $sums;
    }
}
