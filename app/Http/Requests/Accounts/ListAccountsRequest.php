<?php

declare(strict_types=1);

namespace App\Http\Requests\Accounts;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The chart is returned whole: it is a tree of a few hundred rows, and a
 * paginated tree cannot be rendered. Every other list paginates.
 */
final class ListAccountsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'format' => ['nullable', 'in:tree,flat'],
            'as_of' => ['nullable', 'date_format:Y-m-d'],
            'export' => ['nullable', 'in:csv'],
        ];
    }
}
