<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Journal;

use DateTimeImmutable;
use RaviStack\Ledger\Account\Side;
use RaviStack\Ledger\Exceptions\InvalidLine;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/**
 * Builds an entry from transaction-currency amounts and works out the base
 * amounts so that rounding cannot unbalance it.
 *
 * Converting each foreign line separately and rounding can leave base debits
 * a minor unit away from base credits even when the foreign amounts balance:
 * €1 + €1 at 1.115 rounds to $1.12 + $1.12 = $2.24, but €2 rounds to $2.23.
 * So lines that share a side, currency and rate are converted as one total
 * and that total is apportioned back across them with Money::allocate.
 */
final class JournalEntryBuilder
{
    /** @var list<array{accountId: int, side: Side, amount: Money, rate: ExchangeRate, memo: ?string, dimensionId: ?int}> */
    private array $lines = [];

    private SourceRef $source;

    private ?string $reference = null;

    public function __construct(
        private readonly Currency $baseCurrency,
        private readonly DateTimeImmutable $date,
        private readonly string $description,
    ) {
        $this->source = SourceRef::manual();
    }

    public function source(SourceRef $source): self
    {
        $this->source = $source;

        return $this;
    }

    public function reference(?string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }

    /**
     * @param  ExchangeRate|null  $rate  required when $amount is not in the base currency
     */
    public function debit(int $accountId, Money $amount, ?ExchangeRate $rate = null, ?string $memo = null, ?int $dimensionId = null): self
    {
        return $this->line($accountId, Side::Debit, $amount, $rate, $memo, $dimensionId);
    }

    /**
     * @param  ExchangeRate|null  $rate  required when $amount is not in the base currency
     */
    public function credit(int $accountId, Money $amount, ?ExchangeRate $rate = null, ?string $memo = null, ?int $dimensionId = null): self
    {
        return $this->line($accountId, Side::Credit, $amount, $rate, $memo, $dimensionId);
    }

    public function build(): JournalEntry
    {
        $baseAmounts = $this->baseAmounts();

        $lines = [];
        foreach ($this->lines as $index => $line) {
            $lines[] = new JournalLine(
                $line['accountId'],
                $line['side'],
                $line['amount'],
                $baseAmounts[$index],
                $line['rate'],
                $line['memo'],
                $line['dimensionId'],
            );
        }

        return new JournalEntry($this->baseCurrency, $this->date, $this->description, $lines, $this->source, $this->reference);
    }

    private function line(int $accountId, Side $side, Money $amount, ?ExchangeRate $rate, ?string $memo, ?int $dimensionId): self
    {
        $isBase = $amount->currency->equals($this->baseCurrency);

        if ($isBase && $rate !== null && ! $rate->isOne()) {
            throw InvalidLine::because('a base-currency line cannot carry an exchange rate other than 1.');
        }

        if (! $isBase && $rate === null) {
            throw InvalidLine::because(sprintf('a %s line needs an exchange rate to %s.', $amount->currency->code, $this->baseCurrency->code));
        }

        if (! $amount->isPositive()) {
            throw InvalidLine::because('amount must be greater than zero.');
        }

        $this->lines[] = [
            'accountId' => $accountId,
            'side' => $side,
            'amount' => $amount,
            'rate' => $isBase ? ExchangeRate::one() : $rate,
            'memo' => $memo,
            'dimensionId' => $dimensionId,
        ];

        return $this;
    }

    /**
     * @return array<int, Money> base amount per line index
     */
    private function baseAmounts(): array
    {
        $groups = [];
        foreach ($this->lines as $index => $line) {
            $key = $line['side']->value.'|'.$line['amount']->currency->code.'|'.$line['rate']->value;
            $groups[$key][] = $index;
        }

        $result = [];
        foreach ($groups as $indexes) {
            $first = $this->lines[$indexes[0]];
            $currency = $first['amount']->currency;

            $groupTotal = Money::sum($currency, array_map(fn (int $i): Money => $this->lines[$i]['amount'], $indexes));
            $groupBase = $first['rate']->convert($groupTotal, $this->baseCurrency);

            $parts = $groupBase->allocate(...array_map(fn (int $i): int => $this->lines[$i]['amount']->amount, $indexes));

            foreach ($indexes as $position => $index) {
                $result[$index] = $parts[$position];
            }
        }

        return $result;
    }
}
