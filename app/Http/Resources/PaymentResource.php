<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Http\Resources\Concerns\PresentsDocuments;
use App\Models\Allocation;
use App\Models\Payment;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects customer, vendor and bankAccount loaded and allocated_minor from
 * withSum. Allocations are included when loaded.
 *
 * @property-read Payment $resource
 */
final class PaymentResource extends JsonApiResource
{
    use PresentsDocuments;

    public function toType(Request $request): string
    {
        return 'payments';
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
        $payment = $this->resource;
        $party = $payment->customer_id !== null ? $payment->customer : $payment->vendor;
        $bank = $payment->bankAccount;
        $base = app(TenantContext::class)->tenant()->base_currency;
        $posted = $payment->status === PaymentStatus::Posted;

        return [
            'number' => $payment->number,
            'direction' => $payment->direction->value,
            'party' => $party === null ? null : [
                'type' => $payment->customer_id !== null ? 'customers' : 'vendors',
                'id' => $party->id,
                'name' => $party->name,
            ],
            'payment_date' => $payment->payment_date->format('Y-m-d'),
            'bank_account' => $bank === null ? null : ['id' => $bank->id, 'name' => $bank->name],
            'currency' => $payment->currency,
            'fx_rate' => $payment->fx_rate,
            'amount' => self::money($payment->amount_minor, $payment->currency),
            'base_amount' => $payment->base_amount_minor === null ? null : self::money($payment->base_amount_minor, $base),
            'bank_amount' => $payment->bank_currency === null || $payment->bank_amount_minor === null
                ? self::money($payment->amount_minor, $payment->currency)
                : self::money($payment->bank_amount_minor, $payment->bank_currency),
            'bank_fx_rate' => $payment->bank_fx_rate,
            'allocated' => self::money($posted ? self::allocated($payment) : 0, $payment->currency),
            'unallocated' => self::money($posted ? $payment->amount_minor - self::allocated($payment) : 0, $payment->currency),
            'method' => $payment->method->value,
            'reference' => $payment->reference,
            'notes' => $payment->notes,
            'status' => $payment->status->value,
            'journal_entry_id' => $payment->journal_entry_id,
            'reversal_entry_id' => $payment->reversal_entry_id,
            'posted_at' => $payment->posted_at?->toIso8601String(),
            'reversed_at' => $payment->reversed_at?->toIso8601String(),
            'allocations' => $payment->relationLoaded('allocations')
                ? $payment->allocations->map(fn (Allocation $a): array => self::allocation($a, $payment->currency))->values()->all()
                : null,
        ];
    }
}
