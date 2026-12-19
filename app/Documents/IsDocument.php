<?php

declare(strict_types=1);

namespace App\Documents;

use App\Enums\DocumentStatus;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/**
 * Relations, casts and the audit snapshot shared by document models.
 *
 * @phpstan-require-implements Document
 */
trait IsDocument
{
    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function voidEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'void_entry_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function controlAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'control_account_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === $this->postedStatus();
    }

    public function total(): Money
    {
        return Money::of($this->total_minor, $this->currency);
    }

    public function currencyCode(): string
    {
        return $this->currency;
    }

    public function documentNumber(): ?string
    {
        return $this->number;
    }

    public function documentStatus(): DocumentStatus
    {
        return $this->status;
    }

    public function voidedAt(): ?CarbonImmutable
    {
        return $this->voided_at;
    }

    public function journalEntryId(): ?int
    {
        return $this->journal_entry_id;
    }

    public function rate(): ExchangeRate
    {
        return new ExchangeRate($this->fx_rate);
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get();

        return [
            'number' => $this->number,
            'party_id' => $this->partyId(),
            'date' => $this->documentDate()->format('Y-m-d'),
            'currency' => $this->currency,
            'fx_rate' => $this->fx_rate,
            'subtotal' => $this->subtotal_minor,
            'discount' => $this->discount_minor,
            'tax' => $this->tax_minor,
            'total' => $this->total_minor,
            'status' => $this->status->value,
            'journal_entry_id' => $this->journal_entry_id,
            'void_entry_id' => $this->void_entry_id,
            'lines' => $lines->map(fn (DocumentLine $line): array => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price_minor,
                'tax_rate_id' => $line->tax_rate_id,
                'tax_rate' => $line->tax_rate,
                'line_total' => $line->line_total_minor,
                'discount' => $line->discount_minor,
                'tax' => $line->tax_minor,
                'account_id' => $line->account_id,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function documentCasts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
            'base_total_minor' => 'integer',
            'voided_at' => 'immutable_datetime',
        ];
    }
}
