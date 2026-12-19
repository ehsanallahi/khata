<?php

declare(strict_types=1);

namespace App\Actions\Sales;

use App\Documents\Allocator;
use App\Models\Allocation;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-3.5: apply open credit from a credit note to an invoice of the same
 * customer. Dated $date, else today, but never before either document.
 */
final readonly class AllocateCreditNote
{
    public function __construct(
        private Allocator $allocator,
        private TenantContext $context,
    ) {}

    public function execute(CreditNote $creditNote, Invoice $invoice, int $amount, ?CarbonImmutable $date = null): Allocation
    {
        return DB::transaction(function () use ($creditNote, $invoice, $amount, $date): Allocation {
            $source = CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);
            $target = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            return $this->allocator->allocate($source, $target, $amount, $date ?? $this->context->today());
        });
    }
}
