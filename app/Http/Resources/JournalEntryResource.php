<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Support\MoneyFormatter;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use LogicException;
use RaviStack\Ledger\Money\Money;

/**
 * Expects lines.account and the reversal relation eager-loaded; strict mode
 * turns a forgotten eager load into an exception rather than an N+1.
 *
 * @property-read JournalEntry $resource
 */
final class JournalEntryResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'journal-entries';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $entry = $this->resource;
        $base = app(TenantContext::class)->tenant()->base_currency;

        $baseDebits = 0;
        $baseCredits = 0;
        $lines = [];

        foreach ($entry->lines as $line) {
            $baseDebits += $line->base_debit_minor;
            $baseCredits += $line->base_credit_minor;
            $lines[] = $this->line($line, $base);
        }

        $reversal = $entry->reversal;

        return [
            'entry_number' => $entry->entry_number,
            'entry_date' => $entry->entry_date->format('Y-m-d'),
            'description' => $entry->description,
            'reference' => $entry->reference,
            'status' => $entry->status->value,
            'source' => [
                'type' => $entry->source_type,
                'id' => $entry->source_id,
                'label' => $entry->sourceLabel(),
            ],
            'posted_at' => $entry->posted_at?->toIso8601String(),
            'reverses_entry_id' => $entry->reversed_entry_id,
            'reversed_by_entry_id' => $reversal?->id,
            'total_debit' => MoneyFormatter::toArray(Money::of($baseDebits, $base)),
            'total_credit' => MoneyFormatter::toArray(Money::of($baseCredits, $base)),
            'lines' => $lines,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(JournalLine $line, string $base): array
    {
        $account = $line->account ?? throw new LogicException("Journal line {$line->id} has no account.");

        return [
            'line_number' => $line->line_number,
            'account' => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
            ],
            'debit' => MoneyFormatter::toArray(Money::of($line->debit_minor, $line->currency)),
            'credit' => MoneyFormatter::toArray(Money::of($line->credit_minor, $line->currency)),
            'base_debit' => MoneyFormatter::toArray(Money::of($line->base_debit_minor, $base)),
            'base_credit' => MoneyFormatter::toArray(Money::of($line->base_credit_minor, $base)),
            'fx_rate' => $line->fx_rate,
            'memo' => $line->memo,
        ];
    }
}
