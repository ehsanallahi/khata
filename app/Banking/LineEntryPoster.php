<?php

declare(strict_types=1);

namespace App\Banking;

use App\Actions\Journal\PostJournalEntry;
use App\Documents\ExchangeRates;
use App\Exceptions\InvalidMatch;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\JournalLine;
use App\Tenancy\TenantContext;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * Posts the entry for (part of) a statement line that has no ledger entry
 * yet: a bank fee, interest, a rule-categorised charge, or the remainder of
 * a split (FR-6.4, FR-6.5). Dated on the statement line, so a closed period
 * refuses it. Money in debits the bank's ledger account and credits the
 * target; money out the reverse. Returns the bank-side journal line, ready
 * to be matched. Runs inside the calling action's transaction.
 */
final readonly class LineEntryPoster
{
    public function __construct(
        private PostJournalEntry $post,
        private ExchangeRates $rates,
        private TenantContext $context,
    ) {}

    public function post(
        BankAccount $bank,
        BankStatementLine $line,
        int $amount,
        int $targetAccountId,
        string $description,
        ?string $fxRate,
        SourceRef $source,
    ): JournalLine {
        $target = Account::query()->find($targetAccountId);

        if ($target === null || $target->id === $bank->account_id || ! $target->is_postable || $target->is_archived) {
            throw new InvalidMatch('Choose an active, postable account other than the bank account itself.');
        }

        $base = new Currency($this->context->tenant()->base_currency);
        $currency = new Currency($bank->currency);
        $date = $line->transaction_date;
        $rate = $currency->equals($base) ? null : $this->rates->resolve($bank->currency, $date, $fxRate);
        $money = Money::of(abs($amount), $currency);

        $builder = (new JournalEntryBuilder($base, $date->toDateTimeImmutable(), mb_substr($description, 0, 1000)))
            ->source($source)
            ->reference($line->reference === null ? null : mb_substr($line->reference, 0, 255));

        if ($amount > 0) {
            $builder->debit($bank->account_id, $money, $rate)->credit($target->id, $money, $rate);
        } else {
            $builder->debit($target->id, $money, $rate)->credit($bank->account_id, $money, $rate);
        }

        $entry = $this->post->execute($builder->build());

        return JournalLine::query()
            ->where('journal_entry_id', $entry->id)
            ->where('account_id', $bank->account_id)
            ->firstOrFail();
    }
}
