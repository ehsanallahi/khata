<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\StatementLineStatus;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A line of a bank statement (FR-6). Immutable apart from its status and
 * its reconciliation stamp. The amount is signed: positive is money in.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $bank_statement_id
 * @property int $bank_account_id
 * @property-read BankAccount $bankAccount
 * @property CarbonImmutable $transaction_date
 * @property string $description
 * @property string|null $reference
 * @property int $amount_minor
 * @property int|null $running_balance_minor
 * @property string $import_hash
 * @property StatementLineStatus $status
 * @property int|null $reconciliation_id
 * @property CarbonImmutable $created_at
 */
final class BankStatementLine extends Model implements Auditable
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = [
        'bank_statement_id', 'bank_account_id', 'transaction_date', 'description', 'reference', 'amount_minor',
        'running_balance_minor', 'import_hash', 'status', 'reconciliation_id',
    ];

    /**
     * @return BelongsTo<BankStatement, $this>
     */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    /**
     * @return BelongsTo<BankAccount, $this>
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /**
     * @return HasMany<BankMatch, $this>
     */
    public function matches(): HasMany
    {
        return $this->hasMany(BankMatch::class);
    }

    /**
     * @return HasMany<BankMatch, $this>
     */
    public function activeMatches(): HasMany
    {
        return $this->hasMany(BankMatch::class)->whereNull('unmatched_at');
    }

    public function isReconciled(): bool
    {
        return $this->reconciliation_id !== null;
    }

    public function auditType(): string
    {
        return 'bank-statement-lines';
    }

    public function auditSnapshot(): array
    {
        return [
            'status' => $this->status->value,
            'reconciliation_id' => $this->reconciliation_id,
            'journal_line_ids' => $this->activeMatches()->orderBy('journal_line_id')->pluck('journal_line_id')->all(),
        ];
    }

    protected function casts(): array
    {
        return [
            'transaction_date' => 'immutable_date',
            'amount_minor' => 'integer',
            'running_balance_minor' => 'integer',
            'status' => StatementLineStatus::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
