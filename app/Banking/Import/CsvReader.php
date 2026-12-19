<?php

declare(strict_types=1);

namespace App\Banking\Import;

/**
 * Splits CSV text into rows of cells. Strips a UTF-8 byte order mark, reads
 * files that are not UTF-8 as Windows-1252 (what spreadsheet exports on
 * Windows produce), honours quoted fields with embedded delimiters and line
 * breaks, and drops rows whose cells are all blank.
 */
final class CsvReader
{
    public static function decode(string $content): string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return $content;
    }

    /**
     * @return list<list<string>>
     */
    public static function rows(string $content, string $delimiter, ?int $limit = null): array
    {
        $handle = fopen('php://temp', 'r+b');
        if ($handle === false) {
            return [];
        }
        fwrite($handle, self::decode($content));
        rewind($handle);

        $rows = [];
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $cells = array_map(static fn ($cell): string => trim((string) $cell), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            $rows[] = $cells;
            if ($limit !== null && count($rows) >= $limit) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }

    /**
     * The delimiter that splits the first lines into the same number of
     * cells, preferring more cells. Falls back to a comma.
     */
    public static function guessDelimiter(string $content): string
    {
        $lines = array_slice(array_values(array_filter(
            preg_split('/\R/', self::decode($content)) ?: [],
            static fn (string $line): bool => trim($line) !== '',
        )), 0, 20);

        $best = ',';
        $bestScore = 0;

        foreach (ImportMapping::DELIMITERS as $delimiter) {
            $counts = array_map(static fn (string $line): int => count(str_getcsv($line, $delimiter, '"', '')), $lines);
            if ($counts === []) {
                continue;
            }
            $frequencies = array_count_values($counts);
            arsort($frequencies);
            $common = (int) array_key_first($frequencies);
            $score = $common > 1 ? $frequencies[$common] * 100 + $common : 0;

            if ($score > $bestScore) {
                $best = $delimiter;
                $bestScore = $score;
            }
        }

        return $best;
    }
}
