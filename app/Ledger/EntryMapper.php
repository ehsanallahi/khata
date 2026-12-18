<?php

declare(strict_types=1);

namespace App\Ledger;

use App\Models\JournalEntry as JournalEntryModel;
use App\Models\JournalLine as JournalLineModel;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\Side;
use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Journal\JournalLine;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/**
 * Translates between the ledger's domain objects and the database rows.
 *
 * Reading rows back always goes through JournalEntry's constructor, so a
 * stored entry that somehow does not balance cannot be reloaded, posted or
 * reversed.
 */
final class EntryMapper
{
    /**
     * @return array<string, mixed>
     */
    public function headerAttributes(JournalEntry $entry): array
    {
        return [
            'entry_date' => $entry->date->format('Y-m-d'),
            'description' => $entry->description,
            'reference' => $entry->reference,
            'source_type' => $entry->source->type,
            'source_id' => $entry->source->id,
            'reversed_entry_id' => $entry->reversesEntryId,
        ];
    }

    /**
     * Bulk insert, one statement per entry. tenant_id is set explicitly here
     * (no model events on a bulk insert); the composite foreign key to
     * journal_entries rejects any mismatch.
     */
    public function insertLines(JournalEntryModel $model, JournalEntry $entry): void
    {
        $rows = [];

        foreach ($entry->lines as $index => $line) {
            $debit = $line->side === Side::Debit;

            $rows[] = [
                'tenant_id' => $model->tenant_id,
                'journal_entry_id' => $model->id,
                'account_id' => $line->accountId,
                'line_number' => $index + 1,
                'debit_minor' => $debit ? $line->amount->amount : 0,
                'credit_minor' => $debit ? 0 : $line->amount->amount,
                'currency' => $line->amount->currency->code,
                'base_debit_minor' => $debit ? $line->baseAmount->amount : 0,
                'base_credit_minor' => $debit ? 0 : $line->baseAmount->amount,
                'fx_rate' => $line->rate->value,
                'memo' => $line->memo,
                'dimension_id' => $line->dimensionId,
            ];
        }

        DB::table((new JournalLineModel)->getTable())->insert($rows);
    }

    public function toDomain(JournalEntryModel $model, string $baseCurrency): JournalEntry
    {
        $base = new Currency($baseCurrency);

        $lines = array_values($model->lines->map(function (JournalLineModel $line) use ($base): JournalLine {
            $debit = $line->debit_minor > 0;

            return new JournalLine(
                $line->account_id,
                $debit ? Side::Debit : Side::Credit,
                Money::of($debit ? $line->debit_minor : $line->credit_minor, $line->currency),
                Money::of($debit ? $line->base_debit_minor : $line->base_credit_minor, $base),
                new ExchangeRate($line->fx_rate),
                $line->memo,
                $line->dimension_id,
            );
        })->all());

        return new JournalEntry(
            $base,
            $model->entry_date,
            $model->description,
            $lines,
            new SourceRef($model->source_type, $model->source_id),
            $model->reference,
            $model->reversed_entry_id,
        );
    }
}
