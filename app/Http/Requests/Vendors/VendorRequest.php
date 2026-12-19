<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendors;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class VendorRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'currency' => [$required, 'string', 'regex:/^[A-Z]{3}$/'],
            'payment_terms_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'payable_account_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('accounts', 'id')->where('tenant_id', app(TenantContext::class)->id())
                    ->where('type', 'liability')->where('is_postable', true)->where('is_archived', false),
            ],
            'is_archived' => ['sometimes', 'boolean'],
        ];
    }
}
