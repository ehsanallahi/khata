<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\ReconciliationStatus;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bank account reconciled up to a statement date (FR-6.6, FR-6.7). The
 * balances are the statement's own figures; what the ledger has cleared is
 * derived from matches, never stored.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $bank_account_id
 * @property-read BankAccount $bankAccount
 * @property CarbonImmutable $statement_date
 * @property int $opening_balance_minor
 * @property int $closing_balance_minor
 * @property ReconciliationStatus $status
 * @property CarbonImmutable|null $finalised_at
 * @property int|null $finalised_by
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Reconciliation extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = [
        'bank_account_id', 'statement_date', 'opening_balance_minor', 'closing_balance_minor', 'status',
        'finalised_at', 'finalised_by', 'created_by',
    ];

    /**
     * @return BelongsTo<BankAccount, $this>
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /**
     * @return HasMany<BankStatementLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    public function isFinalised(): bool
    {
        return $this->status === ReconciliationStatus::Finalised;
    }

    public function auditType(): string
    {
        return 'reconciliations';
    }

    public function auditSnapshot(): array
    {
        return [
            'bank_account_id' => $this->bank_account_id,
            'statement_date' => $this->statement_date->format('Y-m-d'),
            'opening_balance' => $this->opening_balance_minor,
            'closing_balance' => $this->closing_balance_minor,
            'status' => $this->status->value,
        ];
    }

    protected function casts(): array
    {
        return [
            'statement_date' => 'immutable_date',
            'opening_balance_minor' => 'integer',
            'closing_balance_minor' => 'integer',
            'status' => ReconciliationStatus::class,
            'finalised_at' => 'immutable_datetime',
        ];
    }
}
