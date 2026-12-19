<?php

declare(strict_types=1);

namespace App\Http\Requests\Accounts;

use App\Ledger\ChartTemplate;
use App\Models\Account;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use RaviStack\Ledger\Account\AccountType;

/**
 * Create (POST) and partial update (PATCH) of an account. On PATCH every
 * field is optional and only the fields sent change. Rules that depend on
 * the ledger — posted lines, parent type, system accounts — are the action's
 * job and answer with a domain code.
 */
final class AccountRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();
        $account = $this->route('account');
        $ignore = $account instanceof Account ? $account->id : null;
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'code' => [
                $required, 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9.\-]*$/',
                Rule::unique('accounts', 'code')->where('tenant_id', $tenantId)->ignore($ignore),
            ],
            'name' => [$required, 'string', 'max:255'],
            'type' => [$required, Rule::enum(AccountType::class)],
            'subtype' => [
                'sometimes', 'nullable', 'string', 'max:50', 'regex:/^[a-z_]+$/',
                // The partial unique index allows one of each system subtype.
                Rule::when(
                    in_array($this->input('subtype'), ChartTemplate::SYSTEM_SUBTYPES, true),
                    [Rule::unique('accounts', 'subtype')->where('tenant_id', $tenantId)->ignore($ignore)],
                ),
            ],
            'parent_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('accounts', 'id')->where('tenant_id', $tenantId),
            ],
            'currency' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'is_postable' => ['sometimes', 'boolean'],
            'is_archived' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The validated fields in the shape UpdateAccount takes.
     *
     * @return array{code?: string, name?: string, type?: AccountType, subtype?: string|null, parent_id?: int|null, currency?: string|null, is_postable?: bool, is_archived?: bool}
     */
    public function changes(): array
    {
        $changes = [];

        if ($this->has('code')) {
            $changes['code'] = $this->string('code')->toString();
        }
        if ($this->has('name')) {
            $changes['name'] = $this->string('name')->toString();
        }
        if ($this->has('type')) {
            $changes['type'] = AccountType::from($this->string('type')->toString());
        }
        if ($this->has('subtype')) {
            $changes['subtype'] = $this->filled('subtype') ? $this->string('subtype')->toString() : null;
        }
        if ($this->has('parent_id')) {
            $changes['parent_id'] = $this->filled('parent_id') ? $this->integer('parent_id') : null;
        }
        if ($this->has('currency')) {
            $changes['currency'] = $this->filled('currency') ? $this->string('currency')->toString() : null;
        }
        if ($this->has('is_postable')) {
            $changes['is_postable'] = $this->boolean('is_postable');
        }
        if ($this->has('is_archived')) {
            $changes['is_archived'] = $this->boolean('is_archived');
        }

        return $changes;
    }
}
