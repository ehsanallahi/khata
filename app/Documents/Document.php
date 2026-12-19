<?php

declare(strict_types=1);

namespace App\Documents;

use App\Audit\Auditable;
use App\Enums\DocumentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/**
 * What the shared document code (totals, line writing, posting, voiding)
 * needs from an invoice, credit note, bill or expense. The models implement
 * it through IsDocument plus a few type-specific methods.
 *
 * @property int $id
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
 */
interface Document extends Auditable
{
    /**
     * @return HasMany<covariant DocumentLine, covariant \Illuminate\Database\Eloquent\Model>
     */
    public function lines(): HasMany;

    /** The status a posted document of this type has. */
    public function postedStatus(): DocumentStatus;

    /** The date the document posts on. */
    public function documentDate(): CarbonImmutable;

    /** The document_sequences name its numbers come from. */
    public function sequenceName(): string;

    /** The source_type its journal entries carry. */
    public function sourceType(): string;

    /** The customer or vendor, if any. */
    public function partyId(): ?int;

    public function isDraft(): bool;

    public function isPosted(): bool;

    public function total(): Money;

    public function currencyCode(): string;

    public function documentNumber(): ?string;

    public function journalEntryId(): ?int;

    public function documentStatus(): DocumentStatus;

    public function voidedAt(): ?CarbonImmutable;

    public function rate(): ExchangeRate;
}
