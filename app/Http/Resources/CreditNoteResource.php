<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\PresentsDocuments;
use App\Models\Allocation;
use App\Models\CreditNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects customer and invoice loaded and allocated_minor from withSum.
 *
 * @property-read CreditNote $resource
 */
final class CreditNoteResource extends JsonApiResource
{
    use PresentsDocuments;

    public function toType(Request $request): string
    {
        return 'credit-notes';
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
        $note = $this->resource;
        $customer = $note->customer;
        $invoice = $note->invoice_id === null ? null : $note->invoice;

        return [
            ...$this->documentAttributes($note),
            'customer' => $customer === null ? null : ['id' => $customer->id, 'name' => $customer->name],
            'invoice' => $invoice === null ? null : ['id' => $invoice->id, 'number' => $invoice->number],
            'issue_date' => $note->issue_date->format('Y-m-d'),
            'reference' => $note->reference,
            'issued_at' => $note->issued_at?->toIso8601String(),
            'unallocated' => self::money($note->isPosted() ? $note->total_minor - self::allocated($note) : 0, $note->currency),
            'allocations' => $note->relationLoaded('allocations')
                ? $note->allocations->map(fn (Allocation $a): array => self::allocation($a, $note->currency))->values()->all()
                : null,
        ];
    }
}
