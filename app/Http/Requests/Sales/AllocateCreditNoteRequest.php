<?php

declare(strict_types=1);

namespace App\Http\Requests\Sales;

use App\Http\Requests\Concerns\ValidatesDocuments;
use Illuminate\Foundation\Http\FormRequest;

final class AllocateCreditNoteRequest extends FormRequest
{
    use ValidatesDocuments;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'invoice_id' => ['required', ...$this->tenantExists('invoices')],
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
