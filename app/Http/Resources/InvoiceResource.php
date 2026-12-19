<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\PresentsDocuments;
use App\Models\Allocation;
use App\Models\Invoice;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects customer loaded and allocated_minor from withSum. Lines and
 * allocations are included when loaded.
 *
 * display_status folds the stored lifecycle and the derived payment state
 * into the SRS's list (draft | issued | sent | partial | paid | void).
 *
 * @property-read Invoice $resource
 */
final class InvoiceResource extends JsonApiResource
{
    use PresentsDocuments;

    public function toType(Request $request): string
    {
        return 'invoices';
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
        $invoice = $this->resource;
        $customer = $invoice->customer;
        $issued = $invoice->isPosted();
        $open = $issued ? $invoice->total_minor - self::allocated($invoice) : 0;
        $today = app(TenantContext::class)->today();

        $display = match (true) {
            ! $issued => $invoice->status->value,
            $open === 0 => 'paid',
            $open < $invoice->total_minor => 'partial',
            $invoice->sent_at !== null => 'sent',
            default => 'issued',
        };

        return [
            ...$this->documentAttributes($invoice),
            'customer' => $customer === null ? null : ['id' => $customer->id, 'name' => $customer->name, 'email' => $customer->email],
            'issue_date' => $invoice->issue_date->format('Y-m-d'),
            'due_date' => $invoice->due_date->format('Y-m-d'),
            'reference' => $invoice->reference,
            'issued_at' => $invoice->issued_at?->toIso8601String(),
            'sent_at' => $invoice->sent_at?->toIso8601String(),
            'open' => self::money($open, $invoice->currency),
            'paid' => self::money($issued ? self::allocated($invoice) : 0, $invoice->currency),
            'display_status' => $display,
            'is_overdue' => $issued && $open > 0 && $invoice->due_date->lt($today),
            'allocations' => $invoice->relationLoaded('allocations')
                ? $invoice->allocations->map(fn (Allocation $a): array => self::allocation($a, $invoice->currency))->values()->all()
                : null,
        ];
    }
}
