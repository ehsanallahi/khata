<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\PresentsDocuments;
use App\Models\Attachment;
use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects vendor and bankAccount loaded. Lines and attachments are included
 * when loaded.
 *
 * @property-read Expense $resource
 */
final class ExpenseResource extends JsonApiResource
{
    use PresentsDocuments;

    public function toType(Request $request): string
    {
        return 'expenses';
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
        $expense = $this->resource;
        $vendor = $expense->vendor_id === null ? null : $expense->vendor;
        $bank = $expense->bankAccount;

        return [
            ...$this->documentAttributes($expense),
            'vendor' => $vendor === null ? null : ['id' => $vendor->id, 'name' => $vendor->name],
            'bank_account' => $bank === null ? null : ['id' => $bank->id, 'name' => $bank->name],
            'expense_date' => $expense->expense_date->format('Y-m-d'),
            'reference' => $expense->reference,
            'posted_at' => $expense->posted_at?->toIso8601String(),
            'attachments' => $expense->relationLoaded('attachments')
                ? $expense->attachments->map(fn (Attachment $a): array => AttachmentResource::present($a))->values()->all()
                : null,
        ];
    }
}
