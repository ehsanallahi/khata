<?php

declare(strict_types=1);

namespace App\Http\Requests\Documents;

use App\Http\Requests\Concerns\ListsRecords;
use Illuminate\Foundation\Http\FormRequest;

final class ListPartiesRequest extends FormRequest
{
    use ListsRecords;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->listRules(['name', 'created_at']),
            'archived' => ['nullable', 'boolean'],
        ];
    }
}
