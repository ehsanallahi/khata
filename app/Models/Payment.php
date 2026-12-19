<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RaviStack\Ledger\Money\ExchangeRate as Rate;
use RaviStack\Ledger\Money\Money;

/**
 * Money received from a customer or paid to a vendor (FR-5). Allocated
 * across documents; whatever is not allocated is the party's credit.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string|null $number
 * @property PaymentDirection $direction
 * @property int|null $customer_id
 * @property int|null $vendor_id
 * @property CarbonImmutable $payment_date
 * @property int $bank_account_id
 * @property int $control_account_id
 * @property string $currency
 * @property string $fx_rate
 * @property string|null $bank_currency
 * @property int|null $bank_amount_minor
 * @property string|null $bank_fx_rate
 * @property int $amount_minor
 * @property int|null $base_amount_minor
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property string|null $notes
 * @property PaymentStatus $status
 * @property int|null $journal_entry_id
 * @property int|null $reversal_entry_id
 * @property CarbonImmutable|null $posted_at
 * @property CarbonImmutable|null $reversed_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Payment extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = [
        'number', 'direction', 'customer_id', 'vendor_id', 'payment_date', 'bank_account_id', 'control_account_id',
        'currency', 'fx_rate', 'amount_minor', 'base_amount_minor', 'bank_currency', 'bank_amount_minor', 'bank_fx_rate', 'method', 'reference', 'notes', 'status',
        'journal_entry_id', 'reversal_entry_id', 'posted_at', 'reversed_at', 'created_by',
    ];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<BankAccount, $this>
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /**
     * @return HasMany<Allocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    public function partyId(): int
    {
        return (int) ($this->customer_id ?? $this->vendor_id);
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    public function rate(): Rate
    {
        return new Rate($this->fx_rate);
    }

    public function isPosted(): bool
    {
        return $this->status === PaymentStatus::Posted;
    }

    public function auditType(): string
    {
        return 'payments';
    }

    public function auditSnapshot(): array
    {
        return [
            'number' => $this->number,
            'direction' => $this->direction->value,
            'party_id' => $this->partyId(),
            'payment_date' => $this->payment_date->format('Y-m-d'),
            'bank_account_id' => $this->bank_account_id,
            'control_account_id' => $this->control_account_id,
            'currency' => $this->currency,
            'fx_rate' => $this->fx_rate,
            'amount' => $this->amount_minor,
            'base_amount' => $this->base_amount_minor,
            'bank_currency' => $this->bank_currency,
            'bank_amount' => $this->bank_amount_minor,
            'bank_fx_rate' => $this->bank_fx_rate,
            'method' => $this->method->value,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'journal_entry_id' => $this->journal_entry_id,
            'reversal_entry_id' => $this->reversal_entry_id,
        ];
    }

    protected function casts(): array
    {
        return [
            'direction' => PaymentDirection::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'payment_date' => 'immutable_date',
            'amount_minor' => 'integer',
            'base_amount_minor' => 'integer',
            'bank_amount_minor' => 'integer',
            'posted_at' => 'immutable_datetime',
            'reversed_at' => 'immutable_datetime',
        ];
    }
}
