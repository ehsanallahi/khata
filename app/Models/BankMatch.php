<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A journal line on the bank's ledger account cleared against a statement
 * line (FR-6.4). Append-only: unmatching stamps unmatched_at. The amount is
 * the journal line's own; it is never copied here.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $bank_statement_line_id
 * @property int $journal_line_id
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $unmatched_at
 * @property int|null $unmatched_by
 */
final class BankMatch extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['bank_statement_line_id', 'journal_line_id', 'created_by', 'unmatched_at', 'unmatched_by'];

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('unmatched_at');
    }

    /**
     * @return BelongsTo<BankStatementLine, $this>
     */
    public function statementLine(): BelongsTo
    {
        return $this->belongsTo(BankStatementLine::class, 'bank_statement_line_id');
    }

    /**
     * @return BelongsTo<JournalLine, $this>
     */
    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class);
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'unmatched_at' => 'immutable_datetime',
        ];
    }
}
