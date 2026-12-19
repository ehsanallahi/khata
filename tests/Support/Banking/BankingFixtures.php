<?php

declare(strict_types=1);

namespace Tests\Support\Banking;

use App\Actions\Banking\ImportStatement;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\JournalLine;

final class BankingFixtures
{
    /** The mapping for csv(): Date, Description, Reference, Amount, Balance. */
    public const array MAPPING = [
        'delimiter' => ',',
        'header_rows' => 1,
        'date_column' => 0,
        'date_format' => 'Y-m-d',
        'description_columns' => [1],
        'reference_column' => 2,
        'amount_mode' => 'signed',
        'amount_column' => 3,
        'in_column' => null,
        'out_column' => null,
        'negate' => false,
        'balance_column' => 4,
        'decimal_separator' => '.',
    ];

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4?: string}>  $rows  date, description, reference, amount, balance
     */
    public static function csv(array $rows): string
    {
        $lines = ['Date,Description,Reference,Amount,Balance'];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(
                static fn (string $cell): string => str_contains($cell, ',') ? '"'.$cell.'"' : $cell,
                [$row[0], $row[1], $row[2], $row[3], $row[4] ?? ''],
            ));
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4?: string}>  $rows
     */
    public static function import(BankAccount $bank, array $rows, string $filename = 'statement.csv'): BankStatement
    {
        return app(ImportStatement::class)->execute($bank, self::csv($rows), $filename, self::MAPPING);
    }

    public static function line(BankStatement $statement, int $index = 0): BankStatementLine
    {
        return BankStatementLine::query()
            ->where('bank_statement_id', $statement->id)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->skip($index)
            ->firstOrFail();
    }

    /** The journal line an entry posted to the bank's ledger account. */
    public static function bankLine(int $entryId, BankAccount $bank): int
    {
        return JournalLine::query()
            ->where('journal_entry_id', $entryId)
            ->where('account_id', $bank->account_id)
            ->valueOrFail('id');
    }
}
