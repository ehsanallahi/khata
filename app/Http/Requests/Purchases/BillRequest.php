<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchases;

use App\Http\Requests\Concerns\ValidatesDocuments;
use Illuminate\Foundation\Http\FormRequest;

final class BillRequest extends FormRequest
{
    use ValidatesDocuments;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', ...$this->tenantExists('vendors')],
            'bill_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:bill_date'],
            'vendor_reference' => ['nullable', 'string', 'max:255'],
            ...$this->lineRules(),
        ];
    }

    /**
     * @return array{vendor_id: int, bill_date: string, due_date: string|null, vendor_reference: string|null, fx_rate: string|null, notes: string|null, discount: int, lines: list<array{description: string, quantity: string, unit_price: int, account_id: int, tax_rate_id: int|null}>}
     */
    public function payload(): array
    {
        return [
            'vendor_id' => $this->integer('vendor_id'),
            'bill_date' => $this->string('bill_date')->toString(),
            'due_date' => $this->optionalString('due_date'),
            'vendor_reference' => $this->optionalString('vendor_reference'),
            'fx_rate' => $this->optionalString('fx_rate'),
            'notes' => $this->optionalString('notes'),
            'discount' => $this->integer('discount'),
            'lines' => $this->linesPayload(),
        ];
    }
}
