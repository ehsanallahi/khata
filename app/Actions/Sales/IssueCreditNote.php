<?php

declare(strict_types=1);

namespace App\Actions\Sales;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\Allocator;
use App\Documents\DocumentPoster;
use App\Documents\Settlement;
use App\Documents\SystemAccounts;
use App\Enums\DocumentStatus;
use App\Exceptions\CreditExceedsInvoice;
use App\Exceptions\InvalidAllocation;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-3.5: issue a draft credit note, posting the reverse of an invoice
 * (Dr income, Dr tax, Cr receivable). Against an invoice, credit notes may
 * not add up to more than it, and by default the credit is allocated to
 * whatever is still open on it; anything beyond that stays as open credit.
 */
final readonly class IssueCreditNote
{
    public function __construct(
        private DocumentPoster $poster,
        private Allocator $allocator,
        private SystemAccounts $systemAccounts,
        private AuditLogger $audit,
    ) {}

    public function execute(CreditNote $creditNote, bool $allocate = true): CreditNote
    {
        return DB::transaction(function () use ($creditNote, $allocate): CreditNote {
            $locked = CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);
            $before = $locked->auditSnapshot();
            $customer = Customer::query()->findOrFail($locked->customer_id);

            // Lock the invoice too: it serialises two credit notes against it.
            $invoice = $locked->invoice_id === null ? null : Invoice::query()->lockForUpdate()->findOrFail($locked->invoice_id);

            if ($invoice !== null) {
                $this->assertWithinInvoice($locked, $invoice);
            }

            $this->poster->post(
                $locked,
                $customer->receivable_account_id ?? $this->systemAccounts->id(SystemAccounts::RECEIVABLE),
                'Credit note',
                $customer->name,
                ['issued_at' => CarbonImmutable::now()],
            );

            $this->audit->record(AuditEvent::Issued, $locked, $before, $locked->auditSnapshot());

            if ($allocate && $invoice !== null) {
                $amount = min(Settlement::open($invoice), $locked->total_minor);

                if ($amount > 0) {
                    $date = $locked->issue_date->max($invoice->issue_date);
                    $this->allocator->allocate($locked, $invoice, $amount, $date);
                }
            }

            return $locked;
        });
    }

    private function assertWithinInvoice(CreditNote $creditNote, Invoice $invoice): void
    {
        if (! $invoice->isPosted() || $invoice->customer_id !== $creditNote->customer_id || $invoice->currency !== $creditNote->currency) {
            throw new InvalidAllocation('A credit note can only be issued against an issued invoice of the same customer and currency.');
        }

        $credited = (int) CreditNote::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', DocumentStatus::Issued->value)
            ->sum('total_minor');

        if ($credited + $creditNote->total_minor > $invoice->total_minor) {
            throw new CreditExceedsInvoice(sprintf(
                'Invoice %s totals %d; %d is already credited, so at most %d more can be.',
                $invoice->number, $invoice->total_minor, $credited, $invoice->total_minor - $credited,
            ));
        }
    }
}
