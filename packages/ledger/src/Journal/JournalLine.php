<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Journal;

use RaviStack\Ledger\Account\Side;
use RaviStack\Ledger\Exceptions\InvalidLine;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Decimal;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/**
 * One line of a journal entry: an account, a side, a positive amount in the
 * transaction currency, and that amount in the base currency.
 *
 * "Exactly one of debit or credit is non-zero" (SRS §3) holds by
 * construction: a line has one side and one positive amount.
 */
final readonly class JournalLine
{
    public function __construct(
        public int $accountId,
        public Side $side,
        public Money $amount,
        public Money $baseAmount,
        public ExchangeRate $rate,
        public ?string $memo = null,
        public ?int $dimensionId = null,
    ) {
        if ($accountId <= 0) {
            throw InvalidLine::because('account id must be positive.');
        }

        if (! $amount->isPositive()) {
            throw InvalidLine::because('amount must be greater than zero.');
        }

        if ($baseAmount->isNegative()) {
            throw InvalidLine::because('base amount cannot be negative.');
        }

        if ($amount->isSameCurrency($baseAmount)) {
            if (! $amount->equals($baseAmount) || ! $rate->isOne()) {
                throw InvalidLine::because('a base-currency line must have rate 1 and base amount equal to its amount.');
            }

            return;
        }

        // A foreign line's base amount may differ from the rounded conversion
        // by at most one minor unit. That slack is what lets a builder
        // apportion a rounded group total across lines (Money::allocate) so
        // the entry balances in base currency; anything further off is a bug.
        $rounded = Decimal::roundHalfUp($rate->exactConversion($amount, $baseAmount->currency));

        if (abs($baseAmount->amount - Decimal::toInt($rounded)) > 1) {
            throw InvalidLine::because(sprintf(
                'base amount %d is not %s × %s (≈ %s ± 1).',
                $baseAmount->amount,
                $amount->toDecimalString().' '.$amount->currency->code,
                $rate->value,
                $rounded,
            ));
        }
    }

    /**
     * A debit in the base currency.
     */
    public static function debit(int $accountId, Money $amount, ?string $memo = null): self
    {
        return new self($accountId, Side::Debit, $amount, $amount, ExchangeRate::one(), $memo);
    }

    /**
     * A credit in the base currency.
     */
    public static function credit(int $accountId, Money $amount, ?string $memo = null): self
    {
        return new self($accountId, Side::Credit, $amount, $amount, ExchangeRate::one(), $memo);
    }

    /**
     * A line in a foreign currency, its base amount converted at the rate.
     */
    public static function foreign(int $accountId, Side $side, Money $amount, ExchangeRate $rate, Currency $base, ?string $memo = null): self
    {
        return new self($accountId, $side, $amount, $rate->convert($amount, $base), $rate, $memo);
    }

    public function isDebit(): bool
    {
        return $this->side === Side::Debit;
    }

    /**
     * The same line on the opposite side; used to build reversals.
     */
    public function mirrored(): self
    {
        return new self(
            $this->accountId,
            $this->side->opposite(),
            $this->amount,
            $this->baseAmount,
            $this->rate,
            $this->memo,
            $this->dimensionId,
        );
    }
}
