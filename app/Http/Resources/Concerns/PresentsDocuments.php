<?php

declare(strict_types=1);

namespace App\Http\Resources\Concerns;

use App\Documents\Document;
use App\Documents\DocumentLine;
use App\Models\Allocation;
use App\Support\MoneyFormatter;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use RaviStack\Ledger\Money\Money;

/**
 * Attributes every document resource shares. Lines are included when
 * loaded (with lines.account and lines.taxRate); allocated amounts come
 * from a withSum('allocations as allocated_minor') subquery when present.
 */
trait PresentsDocuments
{
    /**
     * @return array<string, mixed>
     */
    protected function documentAttributes(Model&Document $document): array
    {
        $currency = $document->currencyCode();
        $base = app(TenantContext::class)->tenant()->base_currency;
        $attributes = $document->getAttributes();

        return [
            'number' => $attributes['number'] ?? null,
            'status' => $document->documentStatus()->value,
            'currency' => $currency,
            'fx_rate' => $attributes['fx_rate'],
            'subtotal' => self::money((int) $attributes['subtotal_minor'], $currency),
            'discount' => self::money((int) $attributes['discount_minor'], $currency),
            'tax' => self::money((int) $attributes['tax_minor'], $currency),
            'total' => self::money((int) $attributes['total_minor'], $currency),
            'base_total' => isset($attributes['base_total_minor']) ? self::money((int) $attributes['base_total_minor'], $base) : null,
            'notes' => $attributes['notes'] ?? null,
            'journal_entry_id' => $document->journalEntryId(),
            'void_entry_id' => isset($attributes['void_entry_id']) ? (int) $attributes['void_entry_id'] : null,
            'voided_at' => $document->voidedAt()?->toIso8601String(),
            'lines' => $document->relationLoaded('lines') ? self::lines($document->getRelation('lines'), $currency) : null,
        ];
    }

    /** The allocated amount from a withSum subquery, zero when not loaded. */
    protected static function allocated(Model $model): int
    {
        return (int) ($model->getAttributes()['allocated_minor'] ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function allocation(Allocation $allocation, string $currency): array
    {
        return [
            'id' => $allocation->id,
            'allocation_date' => $allocation->allocation_date->format('Y-m-d'),
            'amount' => self::money($allocation->amount_minor, $currency),
            'payment' => $allocation->payment_id === null ? null : [
                'id' => $allocation->payment_id,
                'number' => $allocation->relationLoaded('payment') ? $allocation->payment?->number : null,
            ],
            'credit_note' => $allocation->credit_note_id === null ? null : [
                'id' => $allocation->credit_note_id,
                'number' => $allocation->relationLoaded('creditNote') ? $allocation->creditNote?->number : null,
            ],
            'invoice' => $allocation->invoice_id === null ? null : [
                'id' => $allocation->invoice_id,
                'number' => $allocation->relationLoaded('invoice') ? $allocation->invoice?->number : null,
            ],
            'bill' => $allocation->bill_id === null ? null : [
                'id' => $allocation->bill_id,
                'number' => $allocation->relationLoaded('bill') ? $allocation->bill?->number : null,
            ],
            'fx_entry_id' => $allocation->fx_entry_id,
            'reversed_at' => $allocation->reversed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{amount: int, currency: string, formatted: string}
     */
    protected static function money(int $amount, string $currency): array
    {
        return MoneyFormatter::toArray(Money::of($amount, $currency));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function lines(mixed $lines, string $currency): array
    {
        $result = [];

        foreach (is_iterable($lines) ? $lines : [] as $line) {
            if ($line instanceof DocumentLine) {
                $result[] = self::line($line, $currency);
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(DocumentLine $line, string $currency): array
    {
        $account = $line->relationLoaded('account') ? $line->account : null;
        $taxRate = $line->relationLoaded('taxRate') ? $line->taxRate : null;

        return [
            'line_number' => $line->line_number,
            'description' => $line->description,
            'quantity' => $line->quantity,
            'unit_price' => self::money($line->unit_price_minor, $currency),
            'tax_rate' => $line->tax_rate_id === null ? null : [
                'id' => $line->tax_rate_id,
                'name' => $taxRate?->name,
                'rate' => $line->tax_rate,
            ],
            'line_total' => self::money($line->line_total_minor, $currency),
            'discount' => self::money($line->discount_minor, $currency),
            'tax' => self::money($line->tax_minor, $currency),
            'net' => self::money($line->net(), $currency),
            'account' => $account === null ? ['id' => $line->account_id] : [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
            ],
        ];
    }
}
