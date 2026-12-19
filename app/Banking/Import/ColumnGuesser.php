<?php

declare(strict_types=1);

namespace App\Banking\Import;

/**
 * A first guess at the mapping for a CSV nobody has mapped yet (FR-6.1):
 * the delimiter, whether the first row is a header, which column holds the
 * date and in what format, and the amount, balance, description and
 * reference columns. Header names are tried first, then the cells.
 *
 * The guess only fills the mapping form; the user sees the parsed preview
 * and corrects it before anything is imported.
 */
final class ColumnGuesser
{
    private const array HEADERS = [
        'date' => '/\b(date|posted|posting|value date|transaction date|booking)\b/i',
        'in' => '/\b(credit|credits|deposit|deposits|paid in|money in|in)\b/i',
        'out' => '/\b(debit|debits|withdrawal|withdrawals|paid out|money out|out)\b/i',
        'amount' => '/\b(amount|value|sum)\b/i',
        'balance' => '/\bbalance\b/i',
        'reference' => '/\b(reference|ref|cheque|check|transaction id|id)\b/i',
        'description' => '/\b(description|details|narrative|narration|memo|payee|particulars|text|name)\b/i',
    ];

    /**
     * @return array<string, mixed> a mapping array; keys may be null where nothing fit
     */
    public static function guess(string $content): array
    {
        $delimiter = CsvReader::guessDelimiter($content);
        $rows = CsvReader::rows($content, $delimiter, 30);
        $width = max(array_map('count', $rows) ?: [0]);

        $headerRows = self::looksLikeHeader($rows[0] ?? []) && isset($rows[1]) ? 1 : 0;
        $header = $headerRows === 1 ? $rows[0] : [];
        $sample = array_slice($rows, $headerRows, 20);

        $columns = [];
        foreach (['date', 'balance', 'in', 'out', 'amount', 'reference', 'description'] as $role) {
            foreach ($header as $index => $name) {
                if (! in_array($index, $columns, true) && preg_match(self::HEADERS[$role], $name) === 1) {
                    $columns[$role] = $index;
                    break;
                }
            }
        }

        $dateColumn = $columns['date'] ?? self::firstDateColumn($sample, $width);
        $dateFormat = $dateColumn === null ? 'Y-m-d' : self::dateFormat(array_column($sample, $dateColumn));
        $decimal = self::decimalSeparator($sample, $delimiter);

        $numeric = array_values(array_filter(
            range(0, max(0, $width - 1)),
            static fn (int $i): bool => $i !== $dateColumn && self::isNumericColumn(array_column($sample, $i), $decimal),
        ));

        $split = isset($columns['in'], $columns['out']);
        $amountColumn = $split ? null : ($columns['amount'] ?? ($numeric[0] ?? null));
        $balanceColumn = $columns['balance'] ?? (! $split && count($numeric) > 1 ? $numeric[count($numeric) - 1] : null);

        $description = $columns['description'] ?? self::longestTextColumn($sample, $width, [$dateColumn, ...$numeric]);

        return [
            'delimiter' => $delimiter,
            'header_rows' => $headerRows,
            'date_column' => $dateColumn,
            'date_format' => $dateFormat,
            'description_columns' => $description === null ? [] : [$description],
            'reference_column' => $columns['reference'] ?? null,
            'amount_mode' => $split ? 'split' : 'signed',
            'amount_column' => $amountColumn,
            'in_column' => $columns['in'] ?? null,
            'out_column' => $columns['out'] ?? null,
            'negate' => false,
            'balance_column' => $balanceColumn === $amountColumn ? null : $balanceColumn,
            'decimal_separator' => $decimal,
        ];
    }

    /**
     * @param  list<string>  $row
     */
    private static function looksLikeHeader(array $row): bool
    {
        if ($row === []) {
            return false;
        }

        foreach ($row as $cell) {
            if (self::anyDateFormat($cell) || preg_match('/^[-+(]?[\p{Sc}\s]*\d[\d.,\s]*\)?$/u', $cell) === 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private static function firstDateColumn(array $rows, int $width): ?int
    {
        for ($i = 0; $i < $width; $i++) {
            $cells = array_filter(array_column($rows, $i), static fn (string $c): bool => $c !== '');
            if ($cells !== [] && self::every($cells, static fn (string $c): bool => self::anyDateFormat($c))) {
                return $i;
            }
        }

        return null;
    }

    private static function anyDateFormat(string $cell): bool
    {
        foreach (ImportMapping::DATE_FORMATS as $format) {
            if (DateParser::parse($cell, $format) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * The first format that reads every cell. Day-first wins over month-first
     * when both read everything, unless a cell's first field is over 12.
     *
     * @param  list<string>  $cells
     */
    private static function dateFormat(array $cells): string
    {
        $cells = array_values(array_filter($cells, static fn (string $c): bool => $c !== ''));

        foreach (ImportMapping::DATE_FORMATS as $format) {
            if ($cells !== [] && self::every($cells, static fn (string $c): bool => DateParser::parse($c, $format) !== null)) {
                return $format;
            }
        }

        return 'Y-m-d';
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private static function decimalSeparator(array $rows, string $delimiter): string
    {
        $comma = 0;
        $dot = 0;
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                if (preg_match('/\d,\d{2}\)?$/', $cell) === 1 && preg_match('/\d\.\d{2}\)?$/', $cell) !== 1) {
                    $comma++;
                } elseif (preg_match('/\d\.\d{2}\)?$/', $cell) === 1) {
                    $dot++;
                }
            }
        }

        return $comma > $dot || ($comma === $dot && $delimiter === ';' && $comma > 0) ? ',' : '.';
    }

    /**
     * @param  list<string>  $cells
     */
    private static function isNumericColumn(array $cells, string $decimal): bool
    {
        $filled = array_values(array_filter($cells, static fn (string $c): bool => $c !== ''));
        if ($filled === []) {
            return false;
        }

        foreach ($filled as $cell) {
            try {
                AmountParser::parse($cell, $decimal, 3);
            } catch (InvalidAmount) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<int|null>  $skip
     */
    private static function longestTextColumn(array $rows, int $width, array $skip): ?int
    {
        $best = null;
        $bestLength = 0;

        for ($i = 0; $i < $width; $i++) {
            if (in_array($i, $skip, true)) {
                continue;
            }
            $length = array_sum(array_map('mb_strlen', array_column($rows, $i)));
            if ($length > $bestLength) {
                $best = $i;
                $bestLength = $length;
            }
        }

        return $best;
    }

    /**
     * @param  array<array-key, string>  $cells
     * @param  callable(string): bool  $test
     */
    private static function every(array $cells, callable $test): bool
    {
        foreach ($cells as $cell) {
            if (! $test($cell)) {
                return false;
            }
        }

        return true;
    }
}
