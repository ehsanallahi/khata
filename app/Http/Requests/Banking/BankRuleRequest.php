<?php

declare(strict_types=1);

namespace App\Http\Requests\Banking;

use App\Enums\BankRuleField;
use App\Enums\BankRuleOperator;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BankRuleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $tenantId = app(TenantContext::class)->id();

        return [
            'name' => [$required, 'string', 'max:255'],
            'bank_account_id' => ['sometimes', 'nullable', 'integer', Rule::exists('bank_accounts', 'id')->where('tenant_id', $tenantId)],
            'priority' => ['sometimes', 'integer', 'between:0,10000'],
            'match_field' => [$required, Rule::enum(BankRuleField::class)],
            'match_operator' => [$required, Rule::enum(BankRuleOperator::class)],
            'match_value' => [$required, 'string', 'max:255', 'regex:/\S/'],
            'target_account_id' => [$required, 'integer', Rule::exists('accounts', 'id')->where('tenant_id', $tenantId)],
            'set_description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
