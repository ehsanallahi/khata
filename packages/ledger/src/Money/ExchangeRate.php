<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Money;

use InvalidArgumentException;

/**
 * Units of the base currency per one unit of a foreign currency, as an exact
 * decimal with up to 8 places — the shape of numeric(18,8) in the schema.
 *
 * "1.08500000" for EUR → USD means €1.00 is worth $1.085.
 */
final readonly class ExchangeRate
{
    public string $value;

    public function __construct(string $value)
    {
        if (preg_match('/^\d{1,10}(\.\d{1,8})?$/', $value) !== 1 || bccomp(Decimal::numeric($value), '0', 8) <= 0) {
            throw new InvalidArgumentException(sprintf(
                '"%s" is not a valid exchange rate: positive, at most 10 integer and 8 decimal digits.',
                $value,
            ));
        }

        // Normalise to 8 decimal places so equal rates compare equal as strings.
        $this->value = bcadd(Decimal::numeric($value), '0', 8);
    }

    public static function one(): self
    {
        return new self('1');
    }

    public function isOne(): bool
    {
        return bccomp($this->value, '1', 8) === 0;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Convert a foreign amount to the target currency, rounding half away
     * from zero to a whole minor unit of the target.
     */
    public function convert(Money $amount, Currency $target): Money
    {
        return Money::of(Decimal::toInt(Decimal::roundHalfUp($this->exactConversion($amount, $target))), $target);
    }

    /**
     * The unrounded converted amount in minor units of the target, as a
     * decimal string. Minor-unit exponents may differ (JPY 0, USD 2, KWD 3),
     * so the result is scaled by 10^(target exponent − source exponent).
     */
    public function exactConversion(Money $amount, Currency $target): string
    {
        $scale = Decimal::pow10($target->exponent - $amount->currency->exponent);

        return Decimal::mul(Decimal::mul((string) $amount->amount, $this->value), $scale);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
