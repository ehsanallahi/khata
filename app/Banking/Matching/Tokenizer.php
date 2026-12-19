<?php

declare(strict_types=1);

namespace App\Banking\Matching;

/**
 * Words for comparing a statement line with a ledger entry. ASCII only, so
 * the SPA's port splits text identically: letters are lowercased, anything
 * that is not a-z or 0-9 separates tokens, numbers lose leading zeros (so
 * "PAY-00012" and "PAY 12" share "12"), and words shorter than three
 * letters are dropped. Numbers of any length are kept: a document number is
 * the strongest signal a bank description carries.
 */
final class Tokenizer
{
    /**
     * @return list<string> unique, in first-seen order
     */
    public static function tokens(string $text): array
    {
        $tokens = [];
        foreach (preg_split('/[^a-z0-9]+/', strtr($text, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')) ?: [] as $part) {
            if ($part === '') {
                continue;
            }
            if (ctype_digit($part)) {
                $part = ltrim($part, '0');
                if ($part === '') {
                    continue;
                }
            } elseif (strlen($part) < 3) {
                continue;
            }
            $tokens[$part] = true;
        }

        return array_map('strval', array_keys($tokens));
    }

    /**
     * Shared tokens over the size of the smaller set, in basis points.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    public static function overlap(array $a, array $b): int
    {
        if ($a === [] || $b === []) {
            return 0;
        }

        return intdiv(count(array_intersect($a, $b)) * 10000, min(count($a), count($b)));
    }
}
