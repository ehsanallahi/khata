<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $journal_entry_id
 * @property int $account_id
 * @property int $line_number
 * @property int $debit_minor
 * @property int $credit_minor
 * @property string $currency
 * @property int $base_debit_minor
 * @property int $base_credit_minor
 * @property string $fx_rate
 * @property string|null $memo
 * @property int|null $dimension_id
 */
final class JournalLine extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = [
        'journal_entry_id',
        'account_id',
        'line_number',
        'debit_minor',
        'credit_minor',
        'currency',
        'base_debit_minor',
        'base_credit_minor',
        'fx_rate',
        'memo',
        'dimension_id',
    ];

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    protected function casts(): array
    {
        return [
            'debit_minor' => 'integer',
            'credit_minor' => 'integer',
            'base_debit_minor' => 'integer',
            'base_credit_minor' => 'integer',
            // Kept as a string: numeric(18,8) must never pass through a float.
            'fx_rate' => 'string',
        ];
    }
}
