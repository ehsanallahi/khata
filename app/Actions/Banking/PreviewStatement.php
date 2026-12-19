<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Banking\Import\ColumnGuesser;
use App\Banking\Import\CsvReader;
use App\Banking\Import\ImportHash;
use App\Banking\Import\ImportMapping;
use App\Banking\Import\ParsedRow;
use App\Banking\Import\StatementParser;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RaviStack\Ledger\Money\Currency;

/**
 * FR-6.1 mapping step: read a CSV without storing anything. Uses the mapping
 * the user sent, else the one remembered for the account, else a guess,
 * and returns the first rows as parsed, every row error, and how many rows
 * are already held (FR-6.2) so the user sees the outcome before importing.
 */
final readonly class PreviewStatement
{
    public const int SAMPLE = 20;

    /**
     * @param  array<string, mixed>|null  $mapping
     * @return array{mapping: array<string, mixed>, mapping_source: string, header: list<string>, raw: list<list<string>>, rows: list<array<string, mixed>>, errors: list<array{row: int, message: string}>, total: int, duplicates: int, ignored: int}
     */
    public function execute(BankAccount $bank, string $content, ?array $mapping): array
    {
        [$mappingArray, $source] = match (true) {
            $mapping !== null => [$mapping, 'given'],
            $bank->import_mapping !== null => [$bank->import_mapping, 'saved'],
            default => [ColumnGuesser::guess($content), 'guessed'],
        };

        $raw = CsvReader::rows($content, (string) ($mappingArray['delimiter'] ?? CsvReader::guessDelimiter($content)), self::SAMPLE + 5);

        try {
            $resolved = ImportMapping::fromArray($mappingArray);
        } catch (InvalidArgumentException $e) {
            if ($source === 'given') {
                throw ValidationException::withMessages(['mapping' => [$e->getMessage()]]);
            }

            // A guess that does not form a full mapping: show the file and let
            // the user map it.
            return [
                'mapping' => $mappingArray,
                'mapping_source' => $source,
                'header' => [],
                'raw' => $raw,
                'rows' => [],
                'errors' => [],
                'total' => 0,
                'duplicates' => 0,
                'ignored' => 0,
            ];
        }

        $result = StatementParser::parse($content, $resolved, (new Currency($bank->currency))->exponent);
        $hashes = ImportHash::forRows($result->rows);

        $duplicates = 0;
        foreach (array_chunk($hashes, 1000) as $chunk) {
            $duplicates += BankStatementLine::query()
                ->where('bank_account_id', $bank->id)
                ->whereIn('import_hash', $chunk)
                ->count();
        }

        return [
            'mapping' => $resolved->toArray(),
            'mapping_source' => $source,
            'header' => $resolved->headerRows > 0 ? ($raw[$resolved->headerRows - 1] ?? []) : [],
            'raw' => array_slice($raw, $resolved->headerRows, self::SAMPLE),
            'rows' => array_map(static fn (ParsedRow $row): array => [
                'row' => $row->row,
                'date' => $row->date,
                'description' => $row->description,
                'reference' => $row->reference,
                'amount' => $row->amount,
                'balance' => $row->balance,
            ], array_slice($result->rows, 0, self::SAMPLE)),
            'errors' => array_slice($result->errors, 0, 50),
            'total' => count($result->rows),
            'duplicates' => $duplicates,
            'ignored' => $result->ignored,
        ];
    }
}
