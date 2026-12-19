<?php

declare(strict_types=1);

namespace App\Http\Requests\Audit;

use Illuminate\Foundation\Http\FormRequest;

final class ListAuditLogsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'auditable_type' => ['nullable', 'in:journal-entries,accounts,periods,fiscal-years'],
            'auditable_id' => ['nullable', 'integer', 'required_with:auditable_type'],
            'sort' => ['nullable', 'in:created_at,-created_at'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }
}
