<?php

declare(strict_types=1);

namespace App\Actions\Sales;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Exceptions\CustomerEmailMissing;
use App\Exceptions\DocumentNotPosted;
use App\Jobs\SendInvoiceEmail;
use App\Models\Customer;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-3.3: queue an issued invoice for email to the customer and mark it
 * sent. The job is dispatched after commit, so it never runs for a send
 * that rolled back.
 */
final readonly class SendInvoice
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice): Invoice {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! $locked->isPosted()) {
                throw new DocumentNotPosted('Only an issued invoice can be sent.');
            }

            $email = Customer::query()->whereKey($locked->customer_id)->value('email');

            if (! is_string($email) || $email === '') {
                throw new CustomerEmailMissing;
            }

            $before = $locked->auditSnapshot();
            $locked->forceFill(['sent_at' => CarbonImmutable::now()])->save();
            $this->audit->record(AuditEvent::Sent, $locked, $before, [...$locked->auditSnapshot(), 'sent_to' => $email]);

            SendInvoiceEmail::dispatch($locked->tenant_id, $locked->id, $email)->afterCommit();

            return $locked;
        });
    }
}
