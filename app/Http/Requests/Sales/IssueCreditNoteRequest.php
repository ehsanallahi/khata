<?php

declare(strict_types=1);

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;

final class IssueCreditNoteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Apply the credit to the original invoice (default), or leave it open.
            'allocate' => ['sometimes', 'boolean'],
        ];
    }
}
