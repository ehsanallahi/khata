<?php

declare(strict_types=1);

namespace App\Documents;

use App\Actions\Journal\PostJournalEntry;
use App\Exceptions\DocumentNotDraft;
use App\Exceptions\DocumentTotalZero;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\JournalEntry as JournalEntryModel;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use RaviStack\Ledger\Account\Side;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/**
 * Posts a draft document: numbers it, builds its journal entry, hands it to
 * PostJournalEntry and marks the document posted. The caller holds the
 * document's row lock and the transaction.
 *
 *                     control account     lines (net)    tax per rate
 *   invoice (FR-3.2)  Dr receivable       Cr income      Cr tax collected
 *   credit note       Cr receivable       Dr income      Dr tax collected
 *   bill (FR-4.1)     Cr payable          Dr expense     Dr tax paid
 *   expense (FR-4.2)  Cr bank             Dr expense     Dr tax paid
 *
 * The entry is built with JournalEntryBuilder, so a foreign-currency
 * document's base amounts are apportioned without rounding drift, and the
 * control line's base amount is the document's base total.
 */
final readonly class DocumentPoster
{
    public function __construct(
        private PostJournalEntry $post,
        private DocumentNumbers $numbers,
        private SystemAccounts $systemAccounts,
        private TenantContext $context,
    ) {}

    /**
     * @param  string  $label  e.g. "Invoice"; the entry reads "Invoice INV-00001 · Acme Ltd"
     * @param  array<string, mixed>  $extra  type-specific columns to set, e.g. issued_at
     */
    public function post(Model&Document $document, int $controlAccountId, string $label, ?string $partyName, array $extra = []): JournalEntryModel
    {
        if (! $document->isDraft()) {
            throw new DocumentNotDraft;
        }

        if ($document->total()->amount <= 0) {
            throw new DocumentTotalZero;
        }

        $number = $this->numbers->next($document->sequenceName());
        $base = new Currency($this->context->tenant()->base_currency);
        $currency = new Currency($document->currencyCode());
        $rate = $currency->equals($base) ? null : $document->rate();

        $description = trim("{$label} {$number}".($partyName === null ? '' : " · {$partyName}"));
        $builder = (new JournalEntryBuilder($base, $document->documentDate()->toDateTimeImmutable(), $description))
            ->source(new SourceRef($document->sourceType(), (int) $document->getKey()))
            ->reference($number);

        $controlSide = $document instanceof Invoice ? Side::Debit : Side::Credit;
        $lineSide = $controlSide->opposite();
        $sales = $document instanceof Invoice || $document instanceof CreditNote;

        // Control line first: its base amount is the document's base total.
        self::add($builder, $controlSide, $controlAccountId, $document->total(), $rate);

        /** @var array<int, array{account: int, amount: int, memo: string}> $tax */
        $tax = [];
        $lines = $document->lines()->with('taxRate')->get();

        foreach ($lines as $line) {
            if ($line->net() > 0) {
                self::add($builder, $lineSide, $line->account_id, Money::of($line->net(), $currency), $rate, $line->description);
            }

            if ($line->tax_minor > 0 && $line->tax_rate_id !== null) {
                $taxRate = $line->taxRate;
                $account = ($sales ? $taxRate?->collected_account_id : $taxRate?->paid_account_id)
                    ?? $this->systemAccounts->id($sales ? SystemAccounts::TAX_PAYABLE : SystemAccounts::TAX_RECOVERABLE);

                $tax[$line->tax_rate_id] ??= ['account' => $account, 'amount' => 0, 'memo' => trim(($taxRate->name ?? '').' '.$line->tax_rate.'%')];
                $tax[$line->tax_rate_id]['amount'] += $line->tax_minor;
            }
        }

        foreach ($tax as $group) {
            self::add($builder, $lineSide, $group['account'], Money::of($group['amount'], $currency), $rate, $group['memo']);
        }

        $entry = $builder->build();
        $posted = $this->post->execute($entry);

        $document->forceFill([
            'number' => $number,
            'status' => $document->postedStatus(),
            'journal_entry_id' => $posted->id,
            'base_total_minor' => $entry->lines[0]->baseAmount->amount,
            'control_account_id' => $controlAccountId,
            ...$extra,
        ])->save();

        return $posted;
    }

    private static function add(JournalEntryBuilder $builder, Side $side, int $accountId, Money $amount, ?ExchangeRate $rate, ?string $memo = null): void
    {
        if ($side === Side::Debit) {
            $builder->debit($accountId, $amount, $rate, $memo);
        } else {
            $builder->credit($accountId, $amount, $rate, $memo);
        }
    }
}
