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
 * An expense (FR-4.2): a bill paid on the spot from a bank or cash
 * account, posted in one step. Its control account is the bank account's
 * ledger account.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $vendor_id
 * @property int $bank_account_id
 * @property CarbonImmutable $expense_date
 * @property string|null $reference
 * @property CarbonImmutable|null $posted_at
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
final class Expense extends Model implements Document
{
    use BelongsToTenant;
    use IsDocument;

    protected $fillable = [
        'vendor_id', 'bank_account_id', 'expense_date', 'reference', 'posted_at',
        'number', 'currency', 'fx_rate', 'subtotal_minor', 'discount_minor', 'tax_minor', 'total_minor',
        'base_total_minor', 'control_account_id', 'notes', 'status', 'journal_entry_id', 'void_entry_id',
        'voided_at', 'created_by',
    ];

    /**
     * @return HasMany<ExpenseLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ExpenseLine::class)->orderBy('line_number');
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'attachable_id')->where('attachable_type', $this->auditType());
    }

    /**
     * @return BelongsTo<BankAccount, $this>
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function postedStatus(): DocumentStatus
    {
        return DocumentStatus::Posted;
    }

    public function documentDate(): CarbonImmutable
    {
        return $this->expense_date;
    }

    public function sequenceName(): string
    {
        return 'expense';
    }

    public function sourceType(): string
    {
        return 'expense';
    }

    public function partyId(): ?int
    {
        return $this->vendor_id;
    }

    public function auditType(): string
    {
        return 'expenses';
    }

    protected function casts(): array
    {
        return [
            'expense_date' => 'immutable_date',
            'posted_at' => 'immutable_datetime',
            ...$this->documentCasts(),
        ];
    }
}
