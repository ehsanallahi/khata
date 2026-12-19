<?php

declare(strict_types=1);

namespace App\Http\Requests\Banking;

use App\Actions\Banking\MatchStatementLine;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /bank-statement-lines/{id}/match and /create-entry (FR-6.4). Match
 * takes journal line ids and, for a split, a remainder; create-entry takes
 * only the remainder's fields, at the top level.
 */
final class MatchRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();
        $entryRules = fn (string $prefix, bool $required): array => [
            "{$prefix}account_id" => [$required ? 'required' : 'required_with:remainder', 'integer', Rule::exists('accounts', 'id')->where('tenant_id', $tenantId)],
            "{$prefix}description" => ['nullable', 'string', 'max:1000'],
            "{$prefix}fx_rate" => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,8})?$/'],
            "{$prefix}rule_id" => ['nullable', 'integer', Rule::exists('bank_rules', 'id')->where('tenant_id', $tenantId)],
        ];

        if ($this->routeIs('bank-statement-lines.create-entry')) {
            return $entryRules('', true);
        }

        return [
            'journal_line_ids' => ['present', 'array', 'max:'.MatchStatementLine::MAX_LINES],
            'journal_line_ids.*' => ['integer', 'distinct'],
            'remainder' => ['nullable', 'array'],
            ...$entryRules('remainder.', false),
        ];
    }

    /**
     * @return list<int>
     */
    public function journalLineIds(): array
    {
        return array_values(array_map('intval', (array) $this->input('journal_line_ids', [])));
    }

    /**
     * @return array{account_id: int, description?: string|null, fx_rate?: string|null, rule_id?: int|null}|null
     */
    public function remainder(): ?array
    {
        $data = $this->routeIs('bank-statement-lines.create-entry') ? $this->validated() : $this->validated('remainder');

        if (! is_array($data) || ! isset($data['account_id'])) {
            return null;
        }

        return [
            'account_id' => (int) $data['account_id'],
            'description' => isset($data['description']) ? (string) $data['description'] : null,
            'fx_rate' => isset($data['fx_rate']) ? (string) $data['fx_rate'] : null,
            'rule_id' => isset($data['rule_id']) ? (int) $data['rule_id'] : null,
        ];
    }
}
