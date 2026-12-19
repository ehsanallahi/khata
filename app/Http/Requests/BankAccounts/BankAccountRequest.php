<?php

declare(strict_types=1);

namespace App\Http\Requests\BankAccounts;

use App\Models\BankAccount;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BankAccountRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $tenantId = app(TenantContext::class)->id();
        $bank = $this->route('bankAccount');

        return [
            'name' => [$required, 'string', 'max:255'],
            'account_id' => [
                $required, 'integer',
                Rule::exists('accounts', 'id')->where('tenant_id', $tenantId),
                Rule::unique('bank_accounts', 'account_id')->where('tenant_id', $tenantId)
                    ->ignore($bank instanceof BankAccount ? $bank->id : null),
            ],
            'currency' => [$required, 'string', 'regex:/^[A-Z]{3}$/'],
            'is_archived' => ['sometimes', 'boolean'],
        ];
    }
}
