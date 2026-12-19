<?php

declare(strict_types=1);

namespace App\Banking\Import;

/**
 * Reads an amount as a bank prints it into integer minor units, as a string
 * throughout: a statement amount never passes through a float.
 *
 * Accepts currency symbols and codes, thousands separators, a leading or
 * trailing minus, parentheses for negatives and a CR/DR suffix. Refuses
 * more decimals than the currency has, so "1.234" read with a "." decimal
 * separator is an error rather than silently 1234 or 1.23.
 */
final class AmountParser
{
    /**
     * @return int|null null for a blank cell
     *
     * @throws InvalidAmount
     */
    public static function parse(string $input, string $decimalSeparator, int $exponent): ?int
    {
        $text = trim(str_replace("\u{00A0}", ' ', $input));
        // Some banks print a dash in the empty one of two amount columns.
        if ($text === '' || $text === '-') {
            return null;
        }

        $negative = false;

        if (preg_match('/^\((.*)\)$/s', $text, $m) === 1) {
            $negative = true;
            $text = trim($m[1]);
        }
        if (preg_match('/^(.*?)\s*(CR|DR)$/i', $text, $m) === 1) {
            $negative = $negative !== (strtoupper($m[2]) === 'DR');
            $text = trim($m[1]);
        }

        // Currency symbols, ISO codes, spaces and apostrophe group separators.
        $text = (string) preg_replace('/\p{Sc}|^[A-Z]{3}\b|\b[A-Z]{3}$|[\s\'’]/u', '', $text);

        if (str_starts_with($text, '-') || str_ends_with($text, '-')) {
            $negative = ! $negative;
            $text = trim($text, '-');
        } elseif (str_starts_with($text, '+')) {
            $text = substr($text, 1);
        }

        $thousands = $decimalSeparator === '.' ? ',' : '.';
        $text = str_replace($thousands, '', $text);

        if (preg_match('/^(\d*)(?:'.preg_quote($decimalSeparator, '/').'(\d*))?$/', $text, $m) !== 1 || ($m[1] === '' && ($m[2] ?? '') === '')) {
            throw new InvalidAmount("\"{$input}\" is not an amount.");
        }

        $whole = ltrim($m[1], '0');
        $fraction = $m[2] ?? '';

        if (strlen($fraction) > $exponent) {
            throw new InvalidAmount("\"{$input}\" has more than {$exponent} decimal places.");
        }
        if (strlen($whole) > 15) {
            throw new InvalidAmount("\"{$input}\" is too large.");
        }

        $minor = (int) (($whole === '' ? '0' : $whole).str_pad($fraction, $exponent, '0'));

        return $negative ? -$minor : $minor;
    }
}
