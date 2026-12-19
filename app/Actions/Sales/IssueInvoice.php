<?php

declare(strict_types=1);

namespace App\Actions\Sales;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\DocumentPoster;
use App\Documents\SystemAccounts;
use App\Models\Customer;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-3.2: issue a draft invoice. Numbers it from the gapless invoice
 * sequence and posts Dr receivable / Cr income per line / Cr tax per rate.
 * In a closed period this fails with period_not_open and the number is
 * given back.
 */
final readonly class IssueInvoice
{
    public function __construct(
        private DocumentPoster $poster,
        private SystemAccounts $systemAccounts,
        private AuditLogger $audit,
    ) {}

    public function execute(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice): Invoice {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $before = $locked->auditSnapshot();
            $customer = Customer::query()->findOrFail($locked->customer_id);

            $this->poster->post(
                $locked,
                $customer->receivable_account_id ?? $this->systemAccounts->id(SystemAccounts::RECEIVABLE),
                'Invoice',
                $customer->name,
                ['issued_at' => CarbonImmutable::now()],
            );

            $this->audit->record(AuditEvent::Issued, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
