<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Journal;

use DateTimeImmutable;
use DateTimeZone;
use RaviStack\Ledger\Exceptions\CurrencyMismatch;
use RaviStack\Ledger\Exceptions\InvalidEntry;
use RaviStack\Ledger\Exceptions\TooFewLines;
use RaviStack\Ledger\Exceptions\UnbalancedEntry;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * A dated group of two or more lines whose debits equal its credits.
 *
 * SRS §3 invariant 1 lives in this constructor: an unbalanced entry cannot be
 * constructed, so it cannot be handed to the posting service, so it cannot be
 * persisted. The database's deferred trigger enforces the same rule again for
 * anything that bypasses this class.
 *
 * Balance rules:
 *  - Base currency: total base debits = total base credits. Always.
 *  - Transaction currency: when every line is in the same currency, total
 *    debits = total credits in that currency as well. When currencies differ
 *    (an FX settlement), only the base-currency rule can apply.
 */
final readonly class JournalEntry
{
    public DateTimeImmutable $date;

    /** @var list<JournalLine> */
    public array $lines;

    /**
     * @param  list<JournalLine>  $lines
     */
    public function __construct(
        public Currency $baseCurrency,
        DateTimeImmutable $date,
        public string $description,
        array $lines,
        public SourceRef $source,
        public ?string $reference = null,
        public ?int $reversesEntryId = null,
    ) {
        if (trim($description) === '') {
            throw InvalidEntry::because('description is required.');
        }

        if (count($lines) < 2) {
            throw new TooFewLines(count($lines));
        }

        foreach ($lines as $line) {
            if (! $line->baseAmount->currency->equals($baseCurrency)) {
                throw new CurrencyMismatch($baseCurrency, $line->baseAmount->currency);
            }
        }

        self::assertBalanced($baseCurrency, $lines);

        // Entries are dated, not timed: keep the calendar date as written.
        $this->date = new DateTimeImmutable($date->format('Y-m-d'), new DateTimeZone('UTC'));
        $this->lines = $lines;
    }

    public function totalDebits(): Money
    {
        return $this->sumBase(true);
    }

    public function totalCredits(): Money
    {
        return $this->sumBase(false);
    }

    /**
     * @return list<int>
     */
    public function accountIds(): array
    {
        return array_values(array_unique(array_map(static fn (JournalLine $line): int => $line->accountId, $this->lines)));
    }

    /**
     * The entry that undoes this one: every line mirrored, dated $date, linked
     * back by reversesEntryId. Same source, so it still traces to the
     * document that produced the original.
     */
    public function reversal(int $originalEntryId, DateTimeImmutable $date, ?string $description = null): self
    {
        return new self(
            $this->baseCurrency,
            $date,
            $description ?? "Reversal of entry {$originalEntryId}: {$this->description}",
            array_map(static fn (JournalLine $line): JournalLine => $line->mirrored(), $this->lines),
            $this->source,
            $this->reference,
            $originalEntryId,
        );
    }

    private function sumBase(bool $debits): Money
    {
        return Money::sum($this->baseCurrency, array_map(
            static fn (JournalLine $line): Money => $line->baseAmount,
            array_filter($this->lines, static fn (JournalLine $line): bool => $line->isDebit() === $debits),
        ));
    }

    /**
     * @param  list<JournalLine>  $lines
     */
    private static function assertBalanced(Currency $base, array $lines): void
    {
        $baseDebits = Money::zero($base);
        $baseCredits = Money::zero($base);

        $first = $lines[0]->amount->currency;
        $singleCurrency = true;
        $debits = Money::zero($first);
        $credits = Money::zero($first);

        foreach ($lines as $line) {
            if ($line->isDebit()) {
                $baseDebits = $baseDebits->add($line->baseAmount);
            } else {
                $baseCredits = $baseCredits->add($line->baseAmount);
            }

            if (! $line->amount->currency->equals($first)) {
                $singleCurrency = false;

                continue;
            }

            if ($line->isDebit()) {
                $debits = $debits->add($line->amount);
            } else {
                $credits = $credits->add($line->amount);
            }
        }

        if ($singleCurrency && ! $debits->equals($credits)) {
            throw UnbalancedEntry::inTransactionCurrency($debits->amount, $credits->amount, $first->code);
        }

        if (! $baseDebits->equals($baseCredits)) {
            throw UnbalancedEntry::inBase($baseDebits->amount, $baseCredits->amount, $base->code);
        }
    }
}
