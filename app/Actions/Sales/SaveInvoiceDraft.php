<?php

declare(strict_types=1);

namespace App\Actions\Sales;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\DraftWriter;
use App\Documents\ExchangeRates;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentNotDraft;
use App\Exceptions\PartyArchived;
use App\Models\Customer;
use App\Models\Invoice;
use App\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Create or replace a draft invoice (FR-3.1). The currency is the
 * customer's; the due date defaults to the customer's payment terms; the
 * exchange rate is the one given or the latest recorded on the issue date.
 */
final readonly class SaveInvoiceDraft
{
    public function __construct(
        private ExchangeRates $rates,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{customer_id: int, issue_date: string, due_date?: string|null, fx_rate?: string|null, reference?: string|null, notes?: string|null, discount?: int, lines: list<array{description: string, quantity: string|int|float, unit_price: int, account_id: int, tax_rate_id?: int|null}>}  $data
     */
    public function execute(?Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data): Invoice {
            $locked = $invoice === null ? new Invoice : Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->exists && ! $locked->isDraft()) {
                throw new DocumentNotDraft;
            }

            $before = $locked->exists ? $locked->auditSnapshot() : null;
            $customer = Customer::query()->findOrFail($data['customer_id']);

            if ($customer->is_archived && $locked->customer_id !== $customer->id) {
                throw new PartyArchived;
            }

            $issueDate = CarbonImmutable::parse($data['issue_date']);

            $locked->fill([
                'customer_id' => $customer->id,
                'issue_date' => $issueDate->format('Y-m-d'),
                'due_date' => $data['due_date'] ?? $issueDate->addDays($customer->payment_terms_days)->format('Y-m-d'),
                'currency' => $customer->currency,
                'fx_rate' => $this->rates->resolve($customer->currency, $issueDate, $data['fx_rate'] ?? null)->value,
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
