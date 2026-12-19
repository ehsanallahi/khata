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
 * A supplier bill (FR-4.1). Approving posts it.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $vendor_id
 * @property CarbonImmutable $bill_date
 * @property CarbonImmutable $due_date
 * @property string|null $vendor_reference
 * @property CarbonImmutable|null $approved_at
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
final class Bill extends Model implements Document
{
    use BelongsToTenant;
    use IsDocument;

    protected $fillable = [
        'vendor_id', 'bill_date', 'due_date', 'vendor_reference', 'approved_at',
        'number', 'currency', 'fx_rate', 'subtotal_minor', 'discount_minor', 'tax_minor', 'total_minor',
        'base_total_minor', 'control_account_id', 'notes', 'status', 'journal_entry_id', 'void_entry_id',
        'voided_at', 'created_by',
    ];

    /**
     * @return HasMany<BillLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(BillLine::class)->orderBy('line_number');
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return HasMany<Allocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    /**
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'attachable_id')->where('attachable_type', $this->auditType());
    }

    public function postedStatus(): DocumentStatus
    {
        return DocumentStatus::Approved;
    }

    public function documentDate(): CarbonImmutable
    {
        return $this->bill_date;
    }

    public function sequenceName(): string
    {
        return 'bill';
    }

    public function sourceType(): string
    {
        return 'bill';
    }

    public function partyId(): int
    {
        return $this->vendor_id;
    }

    public function auditType(): string
    {
        return 'bills';
    }

    protected function casts(): array
    {
        return [
            'bill_date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'approved_at' => 'immutable_datetime',
            ...$this->documentCasts(),
        ];
    }
}
