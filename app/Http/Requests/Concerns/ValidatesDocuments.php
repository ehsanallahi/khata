<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

/**
 * Rules shared by document requests. Money is integer minor units; an
 * exchange rate is a decimal string, never a float.
 */
trait ValidatesDocuments
{
    protected const int MAX_AMOUNT = 999_999_999_999_999;

    protected const string RATE_PATTERN = '/^\d{1,10}(\.\d{1,8})?$/';

    /**
     * @return array<string, list<mixed>>
     */
    protected function lineRules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*' => ['array:description,quantity,unit_price,account_id,tax_rate_id'],
            'lines.*.description' => ['required', 'string', 'max:1000'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,10}(\.\d{1,4})?$/'],
            'lines.*.unit_price' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'lines.*.account_id' => [
                'required', 'integer',
                Rule::exists('accounts', 'id')->where('tenant_id', $tenantId)->where('is_postable', true)->where('is_archived', false),
            ],
            'lines.*.tax_rate_id' => [
                'nullable', 'integer',
                Rule::exists('tax_rates', 'id')->where('tenant_id', $tenantId)->where('is_archived', false),
            ],
            'discount' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'fx_rate' => ['nullable', 'string', 'regex:'.self::RATE_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * The validated lines, typed for the draft actions.
     *
     * @return list<array{description: string, quantity: string, unit_price: int, account_id: int, tax_rate_id: int|null}>
     */
    public function linesPayload(): array
    {
        $lines = [];

        foreach ((array) $this->validated('lines') as $row) {
            $row = (array) $row;
            $lines[] = [
                'description' => (string) $row['description'],
                'quantity' => (string) $row['quantity'],
                'unit_price' => (int) $row['unit_price'],
                'account_id' => (int) $row['account_id'],
                'tax_rate_id' => isset($row['tax_rate_id']) ? (int) $row['tax_rate_id'] : null,
            ];
        }

        return $lines;
    }

    /**
     * @return list<array{document_id: int, amount: int}>
     */
    public function allocationsPayload(): array
    {
        $allocations = [];

        foreach ((array) $this->validated('allocations', []) as $row) {
            $row = (array) $row;
            $allocations[] = ['document_id' => (int) $row['document_id'], 'amount' => (int) $row['amount']];
        }

        return $allocations;
    }

    protected function optionalString(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->toString() : null;
    }

    protected function optionalInt(string $key): ?int
    {
        return $this->filled($key) ? $this->integer($key) : null;
    }

    /**
     * @return list<mixed>
     */
    protected function tenantExists(string $table, bool $active = false): array
    {
        $rule = Rule::exists($table, 'id')->where('tenant_id', app(TenantContext::class)->id());

        return ['integer', $active ? $rule->where('is_archived', false) : $rule];
    }
}
