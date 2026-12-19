<?php

declare(strict_types=1);

namespace App\Banking\Import;

use InvalidArgumentException;

/**
 * How a bank's CSV maps onto statement lines (FR-6.1). Remembered per bank
 * account once an import succeeds. Columns are zero-based indexes.
 *
 * Amounts come either from one signed column, or from separate money-in and
 * money-out columns ("split"). `negate` flips the sign for banks that print
 * money out as a positive number in a signed column.
 */
final readonly class ImportMapping
{
    public const array DELIMITERS = [',', ';', "\t", '|'];

    public const array DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'm/d/Y', 'd.m.Y', 'd-m-Y', 'Y/m/d', 'd/m/y', 'm/d/y', 'd M Y', 'd-M-Y', 'd-M-y'];

    /**
     * @param  list<int>  $descriptionColumns
     */
    public function __construct(
        public string $delimiter,
        public int $headerRows,
        public int $dateColumn,
        public string $dateFormat,
        public array $descriptionColumns,
        public ?int $referenceColumn,
        public string $amountMode,
        public ?int $amountColumn,
        public ?int $inColumn,
        public ?int $outColumn,
        public bool $negate,
        public ?int $balanceColumn,
        public string $decimalSeparator,
    ) {
        if (! in_array($delimiter, self::DELIMITERS, true)) {
            throw new InvalidArgumentException('Unsupported delimiter.');
        }
        if (! in_array($dateFormat, self::DATE_FORMATS, true)) {
            throw new InvalidArgumentException('Unsupported date format.');
        }
        if (! in_array($decimalSeparator, ['.', ','], true)) {
            throw new InvalidArgumentException('The decimal separator must be "." or ",".');
        }
        if ($headerRows < 0 || $headerRows > 20) {
            throw new InvalidArgumentException('Header rows must be between 0 and 20.');
        }
        if ($descriptionColumns === [] || count($descriptionColumns) > 3) {
            throw new InvalidArgumentException('Map one to three description columns.');
        }
        if ($amountMode === 'signed' ? $amountColumn === null : ($amountMode !== 'split' || $inColumn === null || $outColumn === null)) {
            throw new InvalidArgumentException('Map an amount column, or both money-in and money-out columns.');
        }

        foreach ([$dateColumn, $referenceColumn, $amountColumn, $inColumn, $outColumn, $balanceColumn, ...$descriptionColumns] as $column) {
            if ($column !== null && ($column < 0 || $column > 99)) {
                throw new InvalidArgumentException('Column indexes must be between 0 and 99.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException when a key is missing or invalid
     */
    public static function fromArray(array $data): self
    {
        $int = static fn (string $key): ?int => isset($data[$key]) && $data[$key] !== '' ? (int) $data[$key] : null;
        $descriptions = array_values(array_map('intval', (array) ($data['description_columns'] ?? [])));

        return new self(
            delimiter: (string) ($data['delimiter'] ?? ','),
            headerRows: (int) ($data['header_rows'] ?? 0),
            dateColumn: $int('date_column') ?? throw new InvalidArgumentException('Map the date column.'),
            dateFormat: (string) ($data['date_format'] ?? 'Y-m-d'),
            descriptionColumns: $descriptions,
            referenceColumn: $int('reference_column'),
            amountMode: (string) ($data['amount_mode'] ?? 'signed'),
            amountColumn: $int('amount_column'),
            inColumn: $int('in_column'),
            outColumn: $int('out_column'),
            negate: (bool) ($data['negate'] ?? false),
            balanceColumn: $int('balance_column'),
            decimalSeparator: (string) ($data['decimal_separator'] ?? '.'),
        );
    }

    /**
     * @return array{delimiter: string, header_rows: int, date_column: int, date_format: string, description_columns: list<int>, reference_column: int|null, amount_mode: string, amount_column: int|null, in_column: int|null, out_column: int|null, negate: bool, balance_column: int|null, decimal_separator: string}
     */
    public function toArray(): array
    {
        return [
            'delimiter' => $this->delimiter,
            'header_rows' => $this->headerRows,
            'date_column' => $this->dateColumn,
            'date_format' => $this->dateFormat,
            'description_columns' => $this->descriptionColumns,
            'reference_column' => $this->referenceColumn,
            'amount_mode' => $this->amountMode,
            'amount_column' => $this->amountColumn,
            'in_column' => $this->inColumn,
            'out_column' => $this->outColumn,
            'negate' => $this->negate,
            'balance_column' => $this->balanceColumn,
            'decimal_separator' => $this->decimalSeparator,
        ];
    }
}
