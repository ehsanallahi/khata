<?php

declare(strict_types=1);

namespace App\Http\Requests\Journal;

use Illuminate\Foundation\Http\FormRequest;

final class ListJournalEntriesRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'in:draft,posted'],
            'source' => ['nullable', 'string', 'max:50'],
            'account' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', 'in:entry_date,-entry_date,entry_number,-entry_number'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }
}
