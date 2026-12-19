<?php

declare(strict_types=1);

namespace App\Http\Requests\Periods;

use Illuminate\Foundation\Http\FormRequest;

final class ListPeriodsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'fiscal_year' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:open,closed,locked'],
            'sort' => ['nullable', 'in:starts_on,-starts_on'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }
}
