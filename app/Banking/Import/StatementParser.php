<?php

declare(strict_types=1);

namespace App\Banking\Import;

/**
 * Applies an ImportMapping to CSV text (FR-6.1). Every row either becomes a
 * ParsedRow or an error naming its row; nothing is guessed per row. Rows
 * with a zero amount are counted and dropped.
 */
final class StatementParser
{
    public const int MAX_ROWS = 10_000;

    public static function parse(string $content, ImportMapping $mapping, int $exponent, ?int $limit = null): ParseResult
    {
        $rows = CsvReader::rows($content, $mapping->delimiter, $limit === null ? null : $limit + $mapping->headerRows);
        $parsed = [];
        $errors = [];
        $ignored = 0;

        foreach (array_slice($rows, $mapping->headerRows) as $index => $cells) {
            $rowNumber = $index + $mapping->headerRows + 1;

            if (count($parsed) + count($errors) + $ignored >= self::MAX_ROWS) {
                $errors[] = ['row' => $rowNumber, 'message' => 'The file has more than '.self::MAX_ROWS.' rows; split it.'];
                break;
            }

            $cell = static fn (?int $column): string => $column === null ? '' : ($cells[$column] ?? '');

            $date = DateParser::parse($cell($mapping->dateColumn), $mapping->dateFormat);
            if ($date === null) {
                $errors[] = ['row' => $rowNumber, 'message' => "Date \"{$cell($mapping->dateColumn)}\" does not match {$mapping->dateFormat}."];

                continue;
            }

            try {
                if ($mapping->amountMode === 'signed') {
                    $amount = AmountParser::parse($cell($mapping->amountColumn), $mapping->decimalSeparator, $exponent) ?? 0;
                } else {
                    $in = abs(AmountParser::parse($cell($mapping->inColumn), $mapping->decimalSeparator, $exponent) ?? 0);
                    $out = abs(AmountParser::parse($cell($mapping->outColumn), $mapping->decimalSeparator, $exponent) ?? 0);
                    $amount = $in - $out;
                }
                $balance = AmountParser::parse($cell($mapping->balanceColumn), $mapping->decimalSeparator, $exponent);
            } catch (InvalidAmount $e) {
                $errors[] = ['row' => $rowNumber, 'message' => $e->getMessage()];

                continue;
            }

            if ($amount === 0) {
                $ignored++;

                continue;
            }

            $description = implode(' ', array_map($cell, $mapping->descriptionColumns));
            $description = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $description)), 0, 2000);
            $reference = mb_substr(trim($cell($mapping->referenceColumn)), 0, 255);

            $parsed[] = new ParsedRow(
                row: $rowNumber,
                date: $date,
                description: $description,
                reference: $reference === '' ? null : $reference,
                amount: $mapping->negate ? -$amount : $amount,
                balance: $balance,
            );
        }

        return new ParseResult($parsed, $errors, $ignored);
    }
}
