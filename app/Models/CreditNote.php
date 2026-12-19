<?php

declare(strict_types=1);

namespace App\Models;

use App\Documents\Document;
use App\Documents\IsDocument;
use App\Enums\DocumentStatus;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A credit note (FR-3.5): the reverse of an invoice, in whole or part.
 * Allocated against the original invoice, or left open as customer credit.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property int|null $invoice_id
 * @property CarbonImmutable $issue_date
 * @property string|null $reference
 * @property CarbonImmutable|null $issued_at
 * @property string|null $number
 * @property string $currency
 * @property string $fx_rate
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property int $tax_minor
 * @property int $total_minor
 * @property int|null $base_total_minor
 * @property int|null $control_account_id
 * @property string|null $notes
 * @property DocumentStatus $status
 * @property int|null $journal_entry_id
 * @property int|null $void_entry_id
 * @property CarbonImmutable|null $voided_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class CreditNote extends Model implements Document
{
    use BelongsToTenant;
    use IsDocument;

    protected $fillable = [
        'customer_id', 'invoice_id', 'issue_date', 'reference', 'issued_at',
        'number', 'currency', 'fx_rate', 'subtotal_minor', 'discount_minor', 'tax_minor', 'total_minor',
        'base_total_minor', 'control_account_id', 'notes', 'status', 'journal_entry_id', 'void_entry_id',
        'voided_at', 'created_by',
    ];

    /**
     * @return HasMany<CreditNoteLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CreditNoteLine::class)->orderBy('line_number');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return HasMany<Allocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    public function postedStatus(): DocumentStatus
    {
        return DocumentStatus::Issued;
    }

    public function documentDate(): CarbonImmutable
    {
        return $this->issue_date;
    }

    public function sequenceName(): string
    {
        return 'credit_note';
    }

    public function sourceType(): string
    {
        return 'credit_note';
    }

    public function partyId(): int
    {
        return $this->customer_id;
    }

    public function auditType(): string
    {
        return 'credit-notes';
    }

    protected function casts(): array
    {
        return [
            'issue_date' => 'immutable_date',
            'issued_at' => 'immutable_datetime',
            ...$this->documentCasts(),
        ];
    }
}
