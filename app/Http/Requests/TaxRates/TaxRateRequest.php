<?php

declare(strict_types=1);

namespace App\Http\Requests\TaxRates;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TaxRateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $account = fn (): array => [
            'sometimes', 'nullable', 'integer',
            Rule::exists('accounts', 'id')->where('tenant_id', app(TenantContext::class)->id())
                ->where('is_postable', true)->where('is_archived', false),
        ];

        return [
            'name' => [$required, 'string', 'max:100'],
            // A percentage with up to four places, 0 to 100.
            'rate' => [$required, 'string', 'regex:/^\d{1,3}(\.\d{1,4})?$/', 'numeric', 'min:0', 'max:100'],
            'collected_account_id' => $account(),
            'paid_account_id' => $account(),
            'effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'is_archived' => ['sometimes', 'boolean'],
        ];
    }
}
