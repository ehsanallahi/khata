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
            'opening_balance' => ['sometimes', 'integer', 'between:-999999999999999,999999999999999'],
            'reconcile_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * The validated input as model attributes.
     *
     * @return array{name?: string, account_id?: int, currency?: string, is_archived?: bool, opening_balance_minor?: int, reconcile_from?: string|null}
     */
    public function payload(): array
    {
        /** @var array{name?: string, account_id?: int, currency?: string, is_archived?: bool, opening_balance?: int, reconcile_from?: string|null} $data */
        $data = $this->validated();

        if (array_key_exists('opening_balance', $data)) {
            $data['opening_balance_minor'] = (int) $data['opening_balance'];
            unset($data['opening_balance']);
        }

        return $data;
    }
}
