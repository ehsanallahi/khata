<?php

declare(strict_types=1);

namespace App\Actions\Sales;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\DraftWriter;
use App\Documents\ExchangeRates;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentNotDraft;
use App\Exceptions\InvalidAllocation;
use App\Exceptions\PartyArchived;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Create or replace a draft credit note (FR-3.5). Against an invoice, it
 * must be that invoice's customer, and it takes the invoice's exchange rate
 * unless one is given, so crediting a foreign invoice in full leaves no FX
 * difference.
 */
final readonly class SaveCreditNoteDraft
{
    public function __construct(
        private ExchangeRates $rates,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{customer_id: int, invoice_id?: int|null, issue_date: string, fx_rate?: string|null, reference?: string|null, notes?: string|null, discount?: int, lines: list<array{description: string, quantity: string|int|float, unit_price: int, account_id: int, tax_rate_id?: int|null}>}  $data
     */
    public function execute(?CreditNote $creditNote, array $data): CreditNote
    {
        return DB::transaction(function () use ($creditNote, $data): CreditNote {
            $locked = $creditNote === null ? new CreditNote : CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);

            if ($locked->exists && ! $locked->isDraft()) {
                throw new DocumentNotDraft;
            }

            $before = $locked->exists ? $locked->auditSnapshot() : null;
            $customer = Customer::query()->findOrFail($data['customer_id']);

            if ($customer->is_archived && $locked->customer_id !== $customer->id) {
                throw new PartyArchived;
            }

            $invoice = isset($data['invoice_id']) ? Invoice::query()->findOrFail($data['invoice_id']) : null;

            if ($invoice !== null && ($invoice->customer_id !== $customer->id || ! $invoice->isPosted())) {
                throw new InvalidAllocation('A credit note can only be raised against an issued invoice of the same customer.');
            }

            $issueDate = CarbonImmutable::parse($data['issue_date']);
            $rate = $data['fx_rate'] ?? $invoice?->fx_rate;

            $locked->fill([
                'customer_id' => $customer->id,
                'invoice_id' => $invoice?->id,
                'issue_date' => $issueDate->format('Y-m-d'),
                'currency' => $customer->currency,
                'fx_rate' => $this->rates->resolve($customer->currency, $issueDate, $rate)->value,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if (! $locked->exists) {
                $locked->forceFill(['status' => DocumentStatus::Draft, 'created_by' => Actor::id()]);
            }

            $locked->save();
            DraftWriter::write($locked, DraftWriter::inputs($data['lines']), $data['discount'] ?? 0);

            $this->audit->record($before === null ? AuditEvent::Created : AuditEvent::Updated, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
