<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Actions\Journal\ReverseJournalEntry;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\Allocator;
use App\Documents\Document;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentHasAllocations;
use App\Exceptions\DocumentNotPosted;
use App\Models\Allocation;
use App\Models\Bill;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Void a posted document by reversing its journal entry (FR-3.4). The record
 * stays, marked void; nothing is deleted.
 *
 * An invoice or bill with anything allocated to it cannot be voided: once
 * money or credit is applied, the correction is a credit note. Voiding a
 * credit note first reverses its allocations, reopening what it settled.
 *
 * The reversal is dated $date, else today in the tenant's timezone, but
 * never before the document itself.
 */
final readonly class VoidDocument
{
    public function __construct(
        private ReverseJournalEntry $reverse,
        private Allocator $allocator,
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    public function execute(Model&Document $document, ?CarbonImmutable $date = null): Model&Document
    {
        return DB::transaction(function () use ($document, $date): Model&Document {
            /** @var Model&Document $locked */
            $locked = $document->newQuery()->lockForUpdate()->findOrFail($document->getKey());

            if (! $locked->isPosted()) {
                throw new DocumentNotPosted('Only a posted document can be voided.');
            }

            $before = $locked->auditSnapshot();
            $date = ($date ?? $this->context->today())->max($locked->documentDate());

            if ($locked instanceof CreditNote) {
                $allocations = Allocation::query()->active()->where('credit_note_id', $locked->id)->orderBy('id')->get();

                foreach ($allocations as $allocation) {
                    // Lock the invoice the allocation settled, as allocating did.
                    Invoice::query()->lockForUpdate()->findOrFail($allocation->invoice_id);
                    $this->allocator->reverse($allocation, $date);
                }
            } elseif ($locked instanceof Invoice || $locked instanceof Bill) {
                // Expenses are paid on the spot; nothing is allocated to them.
                $column = $locked instanceof Invoice ? 'invoice_id' : 'bill_id';

                if (Allocation::query()->active()->where($column, $locked->id)->exists()) {
                    throw new DocumentHasAllocations;
                }
            }

            $reversal = $this->reverse->execute(
                JournalEntry::query()->findOrFail($locked->journalEntryId()),
                $date->toDateTimeImmutable(),
                "Void of {$locked->documentNumber()}",
            );

            $locked->forceFill([
                'status' => DocumentStatus::Void,
                'void_entry_id' => $reversal->id,
                'voided_at' => CarbonImmutable::now(),
            ])->save();

            $this->audit->record(AuditEvent::Voided, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
