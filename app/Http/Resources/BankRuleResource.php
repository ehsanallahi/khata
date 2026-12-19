<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\BankRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects targetAccount and bankAccount loaded.
 *
 * @property-read BankRule $resource
 */
final class BankRuleResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'bank-rules';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $rule = $this->resource;
        $account = $rule->targetAccount;

        return [
            'name' => $rule->name,
            'bank_account' => $rule->bankAccount === null ? null : ['id' => $rule->bankAccount->id, 'name' => $rule->bankAccount->name],
            'priority' => $rule->priority,
            'match_field' => $rule->match_field->value,
            'match_operator' => $rule->match_operator->value,
            'match_value' => $rule->match_value,
            'target_account' => $account === null ? null : ['id' => $account->id, 'code' => $account->code, 'name' => $account->name],
            'set_description' => $rule->set_description,
            'is_active' => $rule->is_active,
        ];
    }
}
