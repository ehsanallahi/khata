<?php

declare(strict_types=1);

namespace App\Support;

use NumberFormatter;
use RaviStack\Ledger\Money\Money;

/**
 * Serialises Money for the API (SRS §7): the integer amount, the currency,
 * and a formatted string. Never a float, never only the formatted string.
 */
final class MoneyFormatter
{
    /**
     * @return array{amount: int, currency: string, formatted: string}
     */
    public static function toArray(Money $money, ?string $locale = null): array
    {
        return [
            'amount' => $money->amount,
            'currency' => $money->currency->code,
            'formatted' => self::format($money, $locale),
        ];
    }

    public static function format(Money $money, ?string $locale = null): string
    {
        $formatter = new NumberFormatter($locale ?? (string) config('app.locale'), NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $money->currency->exponent);

        // The intl API takes a float. Feeding it the exact decimal string
        // keeps it exact up to 15 significant digits, ~a trillion in major
        // units; beyond that, fall back to the exact string rather than show
        // a rounded figure.
        $decimal = $money->toDecimalString();

        if (strlen(ltrim(str_replace(['-', '.'], '', $decimal), '0')) > 15) {
            return $decimal.' '.$money->currency->code;
        }

        $formatted = $formatter->formatCurrency((float) $decimal, $money->currency->code);

        return $formatted === false ? $decimal.' '.$money->currency->code : $formatted;
    }
}
