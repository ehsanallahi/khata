<?php

declare(strict_types=1);

namespace App\Actions\Purchases;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\DraftWriter;
use App\Documents\ExchangeRates;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentNotDraft;
use App\Exceptions\PartyArchived;
use App\Models\Bill;
use App\Models\Vendor;
use App\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Create or replace a draft bill (FR-4.1), mirroring invoices.
 */
final readonly class SaveBillDraft
{
    public function __construct(
        private ExchangeRates $rates,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{vendor_id: int, bill_date: string, due_date?: string|null, vendor_reference?: string|null, fx_rate?: string|null, notes?: string|null, discount?: int, lines: list<array{description: string, quantity: string|int|float, unit_price: int, account_id: int, tax_rate_id?: int|null}>}  $data
     */
    public function execute(?Bill $bill, array $data): Bill
    {
        return DB::transaction(function () use ($bill, $data): Bill {
            $locked = $bill === null ? new Bill : Bill::query()->lockForUpdate()->findOrFail($bill->id);

            if ($locked->exists && ! $locked->isDraft()) {
                throw new DocumentNotDraft;
            }

            $before = $locked->exists ? $locked->auditSnapshot() : null;
            $vendor = Vendor::query()->findOrFail($data['vendor_id']);

            if ($vendor->is_archived && $locked->vendor_id !== $vendor->id) {
                throw new PartyArchived;
            }

            $billDate = CarbonImmutable::parse($data['bill_date']);

            $locked->fill([
                'vendor_id' => $vendor->id,
                'bill_date' => $billDate->format('Y-m-d'),
                'due_date' => $data['due_date'] ?? $billDate->addDays($vendor->payment_terms_days)->format('Y-m-d'),
                'vendor_reference' => $data['vendor_reference'] ?? null,
                'currency' => $vendor->currency,
                'fx_rate' => $this->rates->resolve($vendor->currency, $billDate, $data['fx_rate'] ?? null)->value,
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
