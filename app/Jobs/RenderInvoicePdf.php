<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Documents\InvoicePdf;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * FR-3.3: renders an invoice PDF off the request. Idempotent: rendering
 * twice writes the same path. Unique per invoice while queued.
 */
final class RenderInvoicePdf implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $invoiceId,
    ) {}

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->invoiceId}";
    }

    public function handle(TenantContext $context): void
    {
        $context->runAs(Tenant::query()->findOrFail($this->tenantId), function (): void {
            $invoice = Invoice::query()->find($this->invoiceId);

            // Deleted while queued (a draft): nothing to render.
            if ($invoice !== null && ! InvoicePdf::exists($invoice)) {
                InvoicePdf::render($invoice);
            }
        });
    }
}
