<?php

declare(strict_types=1);

namespace App\Http\Requests\Sales;

use App\Http\Requests\Concerns\ValidatesDocuments;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create or replace a draft invoice: the whole document every time, as with
 * journal drafts.
 */
final class InvoiceRequest extends FormRequest
{
    use ValidatesDocuments;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', ...$this->tenantExists('customers')],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'reference' => ['nullable', 'string', 'max:255'],
            ...$this->lineRules(),
        ];
    }

    /**
     * @return array{customer_id: int, issue_date: string, due_date: string|null, fx_rate: string|null, reference: string|null, notes: string|null, discount: int, lines: list<array{description: string, quantity: string, unit_price: int, account_id: int, tax_rate_id: int|null}>}
     */
    public function payload(): array
    {
        return [
            'customer_id' => $this->integer('customer_id'),
            'issue_date' => $this->string('issue_date')->toString(),
            'due_date' => $this->optionalString('due_date'),
            'fx_rate' => $this->optionalString('fx_rate'),
            'reference' => $this->optionalString('reference'),
            'notes' => $this->optionalString('notes'),
            'discount' => $this->integer('discount'),
            'lines' => $this->linesPayload(),
        ];
    }
}
