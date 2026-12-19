<?php

declare(strict_types=1);

namespace App\Http\Requests\Documents;

use App\Http\Requests\Concerns\ListsRecords;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters for invoice, credit note, bill, expense and payment lists.
 * status accepts a stored status (draft, issued, void, ...) or, for
 * invoices, bills and credit notes, a derived one (open, unpaid, partial,
 * paid, overdue). open means anything not fully settled.
 */
final class ListDocumentsRequest extends FormRequest
{
    use ListsRecords;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->listRules(['date', 'number', 'total', 'due_date']),
            'status' => ['nullable', 'string', 'in:draft,issued,approved,posted,void,reversed,open,unpaid,partial,paid,overdue'],
            'party_id' => ['nullable', 'integer'],
            // Payments: customer and vendor ids overlap, so a party filter
            // needs the direction to say which kind of party it is.
            'direction' => ['nullable', 'in:received,made', Rule::requiredIf(fn (): bool => $this->routeIs('payments.index') && $this->filled('party_id'))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
