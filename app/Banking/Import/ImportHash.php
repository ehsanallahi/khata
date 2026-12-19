<?php

declare(strict_types=1);

namespace App\Banking\Import;

/**
 * The digest that makes re-importing an overlapping statement idempotent
 * (SRS §4, FR-6.2): date, amount, normalised description and running
 * balance, plus an occurrence number.
 *
 * The occurrence number is what keeps two genuinely identical rows apart.
 * Two $4.50 coffees on one day with no running balance would otherwise hash
 * the same and the second would be dropped as a duplicate. The nth identical
 * row in a file hashes with n, so a file imported again yields the same
 * hashes, and an overlapping file dedupes its copies of rows already held.
 *
 * One case stays ambiguous: a statement split mid-day between two files, so
 * that each file holds one of two identical rows and there is no running
 * balance. The second file's row then hashes as occurrence 1 and is skipped.
 * A running balance column removes the ambiguity.
 */
final class ImportHash
{
    /**
     * @param  list<ParsedRow>  $rows
     * @return list<string> one hash per row, in order
     */
    public static function forRows(array $rows): array
    {
        $seen = [];
        $hashes = [];

        foreach ($rows as $row) {
            $key = implode("\x1F", [$row->date, (string) $row->amount, self::normalise($row->description), $row->balance === null ? '' : (string) $row->balance]);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $hashes[] = hash('sha256', $key."\x1F".$seen[$key]);
        }

        return $hashes;
    }

    public static function normalise(string $description): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $description)));
    }
}
