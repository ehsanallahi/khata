<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Money;

use InvalidArgumentException;
use OverflowException;
use RaviStack\Ledger\Exceptions\CurrencyMismatch;

/**
 * An amount in integer minor units of one currency (SRS §3 "Money").
 *
 * Immutable. Never constructed from, and never converted to, a float.
 * Arithmetic between different currencies throws.
 */
final readonly class Money
{
    private function __construct(
        public int $amount,
        public Currency $currency,
    ) {}

    public static function of(int $minorUnits, Currency|string $currency): self
    {
        return new self($minorUnits, Currency::of($currency));
    }

    public static function zero(Currency|string $currency): self
    {
        return new self(0, Currency::of($currency));
    }

    /**
     * @param  iterable<self>  $amounts
     */
    public static function sum(Currency|string $currency, iterable $amounts): self
    {
        $total = self::zero($currency);

        foreach ($amounts as $amount) {
            $total = $total->add($amount);
        }

        return $total;
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->amount + $other->amount), $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->amount - $other->amount), $this->currency);
    }

    public function negate(): self
    {
        return new self(self::checked(-$this->amount), $this->currency);
    }

    public function absolute(): self
    {
        return $this->amount < 0 ? $this->negate() : $this;
    }

    /**
     * Multiply by an integer or an exact decimal string ("0.175"), rounding the
     * result half away from zero to a whole minor unit.
     */
    public function multiply(int|string $factor): self
    {
        $factor = (string) $factor;
        Decimal::assertNumeric($factor);

        $product = Decimal::roundHalfUp(Decimal::mul((string) $this->amount, $factor));

        return new self(Decimal::toInt($product), $this->currency);
    }

    /**
     * Split this amount across ratios without losing or inventing a minor
     * unit: the parts always sum to exactly this amount.
     *
     * Largest-remainder method. Each part is the floor of its exact share;
     * the leftover units go one each to the parts with the largest fractional
     * remainders, ties broken by position. So every part is within one minor
     * unit of its exact share. Tax and discount apportionment must use this.
     *
     * @return list<self> one part per ratio, in order
     */
    public function allocate(int ...$ratios): array
    {
        // Variadics can arrive with string keys via named arguments.
        $ratios = array_values($ratios);

        if ($ratios === []) {
            throw new InvalidArgumentException('Allocation needs at least one ratio.');
        }

        foreach ($ratios as $ratio) {
            if ($ratio < 0) {
                throw new InvalidArgumentException('Allocation ratios cannot be negative.');
            }
        }

        $total = array_reduce($ratios, static fn (string $sum, int $r): string => bcadd($sum, (string) $r, 0), '0');

        if ($total === '0') {
            throw new InvalidArgumentException('Allocation ratios cannot all be zero.');
        }

        $negative = $this->amount < 0;
        $magnitude = ltrim((string) $this->amount, '-');

        $parts = [];
        $remainders = [];
        $allocated = '0';

        foreach ($ratios as $index => $ratio) {
            $numerator = bcmul($magnitude, (string) $ratio, 0);
            $share = bcdiv($numerator, $total, 0);   // floor, since all operands are non-negative
            $parts[$index] = $share;
            $remainders[$index] = bcmod($numerator, $total, 0);
            $allocated = bcadd($allocated, $share, 0);
        }

        $leftover = (int) bcsub($magnitude, $allocated, 0);

        // Largest remainder first; equal remainders keep their original order.
        $order = array_keys($remainders);
        usort($order, static fn (int $a, int $b): int => bccomp($remainders[$b], $remainders[$a], 0) ?: $a <=> $b);

        for ($i = 0; $i < $leftover; $i++) {
            $parts[$order[$i]] = bcadd($parts[$order[$i]], '1', 0);
        }

        return array_map(
            fn (string $part): self => new self(Decimal::toInt($negative ? '-'.$part : $part), $this->currency),
            array_values($parts),
        );
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isPositive(): bool
    {
        return $this->amount > 0;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function equals(self $other): bool
    {
        return $this->currency->equals($other->currency) && $this->amount === $other->amount;
    }

    /**
     * @return -1|0|1
     */
    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount <=> $other->amount;
    }

    public function greaterThan(self $other): bool
    {
        return $this->compare($other) === 1;
    }

    public function lessThan(self $other): bool
    {
        return $this->compare($other) === -1;
    }

    public function isSameCurrency(self $other): bool
    {
        return $this->currency->equals($other->currency);
    }

    /**
     * Exact decimal string in major units, e.g. "1250.00". For display and
     * export only; never parse it back into arithmetic.
     */
    public function toDecimalString(): string
    {
        $exponent = $this->currency->exponent;

        if ($exponent === 0) {
            return (string) $this->amount;
        }

        $digits = str_pad(ltrim((string) $this->amount, '-'), $exponent + 1, '0', STR_PAD_LEFT);

        return ($this->amount < 0 ? '-' : '')
            .substr($digits, 0, -$exponent).'.'.substr($digits, -$exponent);
    }

    private function assertSameCurrency(self $other): void
    {
        if (! $this->currency->equals($other->currency)) {
            throw new CurrencyMismatch($this->currency, $other->currency);
        }
    }

    /**
     * PHP silently turns an overflowing int expression into a float. Refuse.
     */
    private static function checked(int|float $result): int
    {
        if (! is_int($result)) {
            throw new OverflowException('Money arithmetic overflowed a 64-bit integer.');
        }

        return $result;
    }
}
