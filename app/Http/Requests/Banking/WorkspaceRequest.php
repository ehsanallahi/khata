<?php

declare(strict_types=1);

namespace App\Http\Requests\Banking;

use App\Models\BankAccount;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkspaceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $bank = $this->route('bankAccount');

        return [
            'statement' => [
                'nullable', 'integer',
                Rule::exists('bank_statements', 'id')
                    ->where('tenant_id', app(TenantContext::class)->id())
                    ->where('bank_account_id', $bank instanceof BankAccount ? $bank->id : 0),
            ],
        ];
    }
}
