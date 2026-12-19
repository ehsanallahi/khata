<?php

declare(strict_types=1);

namespace App\Documents;

use App\Exceptions\DocumentNotDraft;
use App\Models\TaxRate;
use Illuminate\Database\Eloquent\Model;
use RaviStack\Ledger\Money\Currency;

/**
 * Writes a draft document's lines and totals. Runs inside the calling
 * action's transaction, with the document row already locked.
 */
final class DraftWriter
{
    /**
     * Turn validated request rows into line inputs, copying each tax rate's
     * current percentage onto the line.
     *
     * @param  list<array{description: string, quantity: string|int|float, unit_price: int, account_id: int, tax_rate_id?: int|null}>  $rows
     * @return list<LineInput>
     */
    public static function inputs(array $rows): array
    {
        $rateIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): ?int => isset($row['tax_rate_id']) ? (int) $row['tax_rate_id'] : null,
            $rows,
        ))));

        /** @var array<int, string> $rates */
        $rates = $rateIds === [] ? [] : TaxRate::query()->whereKey($rateIds)->pluck('rate', 'id')->all();

        return array_map(static function (array $row) use ($rates): LineInput {
            $rateId = isset($row['tax_rate_id']) ? (int) $row['tax_rate_id'] : null;

            return new LineInput(
                description: $row['description'],
                quantity: self::quantity($row['quantity']),
                unitPrice: (int) $row['unit_price'],
                accountId: (int) $row['account_id'],
                taxRateId: $rateId,
                taxRate: $rateId === null ? null : $rates[$rateId],
            );
        }, $rows);
    }

    /**
     * @param  list<LineInput>  $lines
     */
    public static function write(Model&Document $document, array $lines, int $discount = 0): Calculation
    {
        if (! $document->isDraft()) {
            throw new DocumentNotDraft;
        }

        $calculation = Calculator::calculate(new Currency($document->currencyCode()), $lines, $discount);

        $document->forceFill([
            'subtotal_minor' => $calculation->subtotal,
            'discount_minor' => $calculation->discount,
            'tax_minor' => $calculation->tax,
            'total_minor' => $calculation->total,
        ])->save();

        $document->lines()->delete();

        foreach ($calculation->lines as $index => $line) {
            $document->lines()->create([
                'line_number' => $index + 1,
                'description' => $line->input->description,
                'quantity' => $line->input->quantity,
                'unit_price_minor' => $line->input->unitPrice,
                'tax_rate_id' => $line->input->taxRateId,
                'tax_rate' => $line->input->taxRate,
                'line_total_minor' => $line->lineTotal,
                'discount_minor' => $line->discount,
                'tax_minor' => $line->tax,
                'account_id' => $line->input->accountId,
            ]);
        }

        return $calculation;
    }

    /**
     * Quantities arrive as JSON numbers or strings; keep them exact.
     */
    private static function quantity(string|int|float $quantity): string
    {
        if (is_float($quantity)) {
            // A JSON number with a fraction. Four decimal places is the
            // column's precision; anything finer was rejected by validation.
            return number_format($quantity, 4, '.', '');
        }

        return (string) $quantity;
    }
}
