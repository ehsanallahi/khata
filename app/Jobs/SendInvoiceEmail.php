<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Documents\InvoicePdf;
use App\Mail\InvoiceMail;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * FR-3.3: emails an issued invoice with its PDF attached. Rendering first
 * if needed makes the job safe to retry on its own.
 */
final class SendInvoiceEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $invoiceId,
        public readonly string $to,
    ) {}

    public function handle(TenantContext $context): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        $context->runAs($tenant, function () use ($tenant): void {
            $invoice = Invoice::query()->with('customer')->findOrFail($this->invoiceId);

            if (! InvoicePdf::exists($invoice)) {
                InvoicePdf::render($invoice);
            }

            Mail::to($this->to)->send(new InvoiceMail($invoice, $tenant->name, InvoicePdf::path($invoice)));
        });
    }
}
