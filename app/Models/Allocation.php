<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of a payment or credit note applied to an invoice or bill. Append-only:
 * reversing the source marks it reversed rather than deleting it.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $payment_id
 * @property int|null $credit_note_id
 * @property int|null $invoice_id
 * @property int|null $bill_id
 * @property CarbonImmutable $allocation_date
 * @property int $amount_minor
 * @property int $target_base_minor
 * @property int $source_base_minor
 * @property int|null $fx_entry_id
 * @property CarbonImmutable|null $reversed_at
 * @property int|null $fx_reversal_entry_id
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
final class Allocation extends Model implements Auditable
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = [
        'payment_id', 'credit_note_id', 'invoice_id', 'bill_id', 'allocation_date', 'amount_minor',
        'target_base_minor', 'source_base_minor', 'fx_entry_id', 'reversed_at', 'fx_reversal_entry_id', 'created_by',
    ];

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('reversed_at');
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<CreditNote, $this>
     */
    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Bill, $this>
     */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function auditType(): string
    {
        return 'allocations';
    }

    public function auditSnapshot(): array
    {
        return [
            'payment_id' => $this->payment_id,
            'credit_note_id' => $this->credit_note_id,
            'invoice_id' => $this->invoice_id,
            'bill_id' => $this->bill_id,
            'allocation_date' => $this->allocation_date->format('Y-m-d'),
            'amount' => $this->amount_minor,
            'target_base' => $this->target_base_minor,
            'source_base' => $this->source_base_minor,
            'fx_entry_id' => $this->fx_entry_id,
            'reversed_at' => $this->reversed_at?->toIso8601String(),
        ];
    }

    protected function casts(): array
    {
        return [
            'allocation_date' => 'immutable_date',
            'amount_minor' => 'integer',
            'target_base_minor' => 'integer',
            'source_base_minor' => 'integer',
            'reversed_at' => 'immutable_datetime',
        ];
    }
}
