<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Documents\PartyView;
use App\Models\Customer;
use App\Support\MoneyFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use LogicException;
use RaviStack\Ledger\Money\Money;

/**
 * Outstanding and credit are derived (App\Documents\PartyBalances).
 *
 * @property-read PartyView $resource
 */
final class CustomerResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'customers';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource->party->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $party = $this->resource->party;

        if (! $party instanceof Customer) {
            throw new LogicException('Expected a customer.');
        }

        return [
            'name' => $party->name,
            'email' => $party->email,
            'billing_address' => $party->billing_address,
            'currency' => $party->currency,
            'payment_terms_days' => $party->payment_terms_days,
            'receivable_account_id' => $party->receivable_account_id,
            'is_archived' => $party->is_archived,
            'outstanding' => MoneyFormatter::toArray(Money::of($this->resource->outstanding, $party->currency)),
            'credit' => MoneyFormatter::toArray(Money::of($this->resource->credit, $party->currency)),
        ];
    }
}
