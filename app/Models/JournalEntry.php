<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\EntryStatus;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Persistence for a journal entry. Posting, reversing and editing drafts go
 * through the Journal actions; a posted row is immutable in the database.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $period_id
 * @property int|null $entry_number
 * @property CarbonImmutable $entry_date
 * @property string $description
 * @property string|null $reference
 * @property string $source_type
 * @property int|null $source_id
 * @property int|null $reversed_entry_id
 * @property EntryStatus $status
 * @property CarbonImmutable|null $posted_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class JournalEntry extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = [
        'period_id',
        'entry_number',
        'entry_date',
        'description',
        'reference',
        'source_type',
        'source_id',
        'reversed_entry_id',
        'status',
        'posted_at',
        'created_by',
    ];

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_number');
    }

    /**
     * @return BelongsTo<Period, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    /**
     * The entry this one reverses, if it is a reversal.
     *
     * @return BelongsTo<self, $this>
     */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_entry_id');
    }

    /**
     * The posted entry that reverses this one, if any.
     *
     * @return HasOne<self, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversed_entry_id')->where('status', EntryStatus::Posted->value);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPosted(): bool
    {
        return $this->status === EntryStatus::Posted;
    }

    public function sourceLabel(): string
    {
        return $this->source_id === null ? $this->source_type : "{$this->source_type}:{$this->source_id}";
    }

    public function auditType(): string
    {
        return 'journal-entries';
    }

    /**
     * Header and lines. Reads the lines fresh unless already loaded, so a
     * snapshot taken before a draft's lines are replaced shows the old ones.
     */
    public function auditSnapshot(): array
    {
        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get();

        return [
            'entry_number' => $this->entry_number,
            'entry_date' => $this->entry_date->format('Y-m-d'),
            'description' => $this->description,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'reversed_entry_id' => $this->reversed_entry_id,
            'lines' => $lines->map(fn (JournalLine $line): array => [
                'account_id' => $line->account_id,
                'debit' => $line->debit_minor,
                'credit' => $line->credit_minor,
                'currency' => $line->currency,
                'base_debit' => $line->base_debit_minor,
                'base_credit' => $line->base_credit_minor,
                'fx_rate' => $line->fx_rate,
                'memo' => $line->memo,
            ])->values()->all(),
        ];
    }

    protected function casts(): array
    {
        return [
            'entry_date' => 'immutable_date',
            'status' => EntryStatus::class,
            'posted_at' => 'immutable_datetime',
            'entry_number' => 'integer',
            'source_id' => 'integer',
        ];
    }
}
