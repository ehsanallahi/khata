<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\BankAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects account loaded.
 *
 * @property-read BankAccount $resource
 */
final class BankAccountResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'bank-accounts';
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
        $bank = $this->resource;
        $account = $bank->account;

        return [
            'name' => $bank->name,
            'currency' => $bank->currency,
            'account' => $account === null ? null : ['id' => $account->id, 'code' => $account->code, 'name' => $account->name],
            'last_reconciled_on' => $bank->last_reconciled_on?->format('Y-m-d'),
            'is_archived' => $bank->is_archived,
        ];
    }
}
