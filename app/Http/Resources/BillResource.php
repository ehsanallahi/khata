<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\PresentsDocuments;
use App\Models\Allocation;
use App\Models\Attachment;
use App\Models\Bill;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects vendor loaded and allocated_minor from withSum. Lines,
 * allocations and attachments are included when loaded.
 *
 * @property-read Bill $resource
 */
final class BillResource extends JsonApiResource
{
    use PresentsDocuments;

    public function toType(Request $request): string
    {
        return 'bills';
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
        $bill = $this->resource;
        $vendor = $bill->vendor;
        $approved = $bill->isPosted();
        $open = $approved ? $bill->total_minor - self::allocated($bill) : 0;

        $display = match (true) {
            ! $approved => $bill->status->value,
            $open === 0 => 'paid',
            $open < $bill->total_minor => 'partial',
            default => 'approved',
        };

        return [
            ...$this->documentAttributes($bill),
            'vendor' => $vendor === null ? null : ['id' => $vendor->id, 'name' => $vendor->name],
            'bill_date' => $bill->bill_date->format('Y-m-d'),
            'due_date' => $bill->due_date->format('Y-m-d'),
            'vendor_reference' => $bill->vendor_reference,
            'approved_at' => $bill->approved_at?->toIso8601String(),
            'open' => self::money($open, $bill->currency),
            'paid' => self::money($approved ? self::allocated($bill) : 0, $bill->currency),
            'display_status' => $display,
            'is_overdue' => $approved && $open > 0 && $bill->due_date->lt(app(TenantContext::class)->today()),
            'allocations' => $bill->relationLoaded('allocations')
                ? $bill->allocations->map(fn (Allocation $a): array => self::allocation($a, $bill->currency))->values()->all()
                : null,
            'attachments' => $bill->relationLoaded('attachments')
                ? $bill->attachments->map(fn (Attachment $a): array => AttachmentResource::present($a))->values()->all()
                : null,
        ];
    }
}
