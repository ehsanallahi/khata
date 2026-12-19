<?php

declare(strict_types=1);

namespace App\Http\Requests\Journal;

use Illuminate\Foundation\Http\FormRequest;

final class ListJournalEntriesRequest extends FormRequest
{
    /**
     * @return array{from?: ?string, to?: ?string, status?: ?string, source?: ?string, account?: ?int, q?: ?string, amount_min?: ?int, amount_max?: ?int, sort?: ?string}
     */
    public function filters(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->toString() : null;
        $int = fn (string $key): ?int => $this->filled($key) ? $this->integer($key) : null;

        return [
            'from' => $text('from'),
            'to' => $text('to'),
            'status' => $text('status'),
            'source' => $text('source'),
            'account' => $int('account'),
            'q' => $text('q'),
            'amount_min' => $int('amount_min'),
            'amount_max' => $int('amount_max'),
            'sort' => $text('sort'),
        ];
    }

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
            'amount_min' => ['nullable', 'integer', 'min:0'],
            'amount_max' => ['nullable', 'integer', 'min:0', 'gte:amount_min'],
            'export' => ['nullable', 'in:csv'],
            'sort' => ['nullable', 'in:entry_date,-entry_date,entry_number,-entry_number'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }
}
