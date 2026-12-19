<?php

declare(strict_types=1);

namespace App\Http\Requests\Sales;

use App\Http\Requests\Concerns\ValidatesDocuments;
use Illuminate\Foundation\Http\FormRequest;

final class CreditNoteRequest extends FormRequest
{
    use ValidatesDocuments;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', ...$this->tenantExists('customers')],
            'invoice_id' => ['nullable', ...$this->tenantExists('invoices')],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:255'],
            ...$this->lineRules(),
        ];
    }

    /**
     * @return array{customer_id: int, invoice_id: int|null, issue_date: string, fx_rate: string|null, reference: string|null, notes: string|null, discount: int, lines: list<array{description: string, quantity: string, unit_price: int, account_id: int, tax_rate_id: int|null}>}
     */
    public function payload(): array
    {
        return [
            'customer_id' => $this->integer('customer_id'),
            'invoice_id' => $this->optionalInt('invoice_id'),
            'issue_date' => $this->string('issue_date')->toString(),
            'fx_rate' => $this->optionalString('fx_rate'),
            'reference' => $this->optionalString('reference'),
            'notes' => $this->optionalString('notes'),
            'discount' => $this->integer('discount'),
            'lines' => $this->linesPayload(),
        ];
    }
}
