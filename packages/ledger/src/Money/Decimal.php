<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Money;

use InvalidArgumentException;
use OverflowException;

/**
 * Exact decimal arithmetic on numeric strings, via bcmath. Internal to the
 * package: nothing here ever touches a float.
 *
 * @internal
 */
final class Decimal
{
    private const int SCALE = 20;

    /**
     * @return numeric-string
     */
    public static function numeric(string $value): string
    {
        if (preg_match('/^-?\d+(\.\d+)?$/', $value) !== 1 || ! is_numeric($value)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a plain decimal number.', $value));
        }

        return $value;
    }

    public static function assertNumeric(string $value): void
    {
        self::numeric($value);
    }

    /**
     * @return numeric-string
     */
    public static function mul(string $a, string $b): string
    {
        return bcmul(self::numeric($a), self::numeric($b), self::SCALE);
    }

    /**
     * @return numeric-string
     */
    public static function pow10(int $exponent): string
    {
        return $exponent >= 0
            ? bcpow('10', (string) $exponent, 0)
            : bcdiv('1', bcpow('10', (string) -$exponent, 0), self::SCALE);
    }

    /**
     * Round to an integer, half away from zero (0.5 → 1, -0.5 → -1).
     *
     * @return numeric-string
     */
    public static function roundHalfUp(string $value): string
    {
        $value = self::numeric($value);
        $negative = str_starts_with($value, '-');
        $magnitude = self::numeric($negative ? substr($value, 1) : $value);

        // bcadd with scale 0 truncates toward zero, so |x| + 0.5 truncated is
        // |x| rounded half up.
        $rounded = bcadd($magnitude, '0.5', 0);

        return $negative && $rounded !== '0' ? self::numeric('-'.$rounded) : $rounded;
    }

    public static function toInt(string $integer): int
    {
        $integer = self::numeric($integer);

        if (bccomp($integer, (string) PHP_INT_MAX, 0) > 0 || bccomp($integer, (string) PHP_INT_MIN, 0) < 0) {
            throw new OverflowException(sprintf('%s does not fit in a 64-bit integer.', $integer));
        }

        return (int) $integer;
    }
}
