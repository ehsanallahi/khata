<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One imported CSV file (FR-6.1). Its lines are the new ones; duplicates
 * of lines already held for the account were skipped and only counted.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $bank_account_id
 * @property-read BankAccount $bankAccount
 * @property CarbonImmutable $imported_at
 * @property string $filename
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property int|null $closing_balance_minor
 * @property int $line_count
 * @property int $skipped_count
 * @property int|null $imported_by
 */
final class BankStatement extends Model implements Auditable
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = [
        'bank_account_id', 'imported_at', 'filename', 'period_start', 'period_end', 'closing_balance_minor',
        'line_count', 'skipped_count', 'imported_by',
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

    public function auditType(): string
    {
        return 'bank-statements';
    }

    public function auditSnapshot(): array
    {
        return [
            'bank_account_id' => $this->bank_account_id,
            'filename' => $this->filename,
            'period_start' => $this->period_start->format('Y-m-d'),
            'period_end' => $this->period_end->format('Y-m-d'),
            'closing_balance' => $this->closing_balance_minor,
            'line_count' => $this->line_count,
            'skipped_count' => $this->skipped_count,
        ];
    }

    protected function casts(): array
    {
        return [
            'imported_at' => 'immutable_datetime',
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'closing_balance_minor' => 'integer',
            'line_count' => 'integer',
            'skipped_count' => 'integer',
        ];
    }
}
