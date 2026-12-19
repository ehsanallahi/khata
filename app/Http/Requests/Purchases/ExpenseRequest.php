<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchases;

use App\Http\Requests\Concerns\ValidatesDocuments;
use Illuminate\Foundation\Http\FormRequest;

final class ExpenseRequest extends FormRequest
{
    use ValidatesDocuments;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = $this->lineRules();
        // Expenses carry no document discount.
        unset($rules['discount']);

        return [
            'bank_account_id' => ['required', ...$this->tenantExists('bank_accounts')],
            'vendor_id' => ['nullable', ...$this->tenantExists('vendors')],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:255'],
            ...$rules,
        ];
    }

    /**
     * @return array{bank_account_id: int, vendor_id: int|null, expense_date: string, fx_rate: string|null, reference: string|null, notes: string|null, lines: list<array{description: string, quantity: string, unit_price: int, account_id: int, tax_rate_id: int|null}>}
     */
    public function payload(): array
    {
        return [
            'bank_account_id' => $this->integer('bank_account_id'),
            'vendor_id' => $this->optionalInt('vendor_id'),
            'expense_date' => $this->string('expense_date')->toString(),
            'fx_rate' => $this->optionalString('fx_rate'),
            'reference' => $this->optionalString('reference'),
            'notes' => $this->optionalString('notes'),
            'lines' => $this->linesPayload(),
        ];
    }
}
