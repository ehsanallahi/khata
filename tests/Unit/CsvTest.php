<?php

declare(strict_types=1);

use App\Support\Csv;

/*
| Exports carry user text; a cell that starts like a formula must not run
| when the file is opened in a spreadsheet (CSV injection).
*/

it('neutralises cells a spreadsheet would treat as a formula', function (string $cell, string $written): void {
    expect(Csv::cell($cell))->toBe($written);
})->with([
    'equals' => ['=1+1', "'=1+1"],
    'plus' => ['+44 20', "'+44 20"],
    'minus text' => ['-cmd', "'-cmd"],
    'at' => ['@SUM(A1)', "'@SUM(A1)"],
    'tab' => ["\tx", "'\tx"],
    'negative amount' => ['-125.00', '-125.00'],
    'plain text' => ['Office rent', 'Office rent'],
    'empty' => ['', ''],
]);

it('writes null as an empty cell and integers as digits', function (): void {
    expect(Csv::cell(null))->toBe('')
        ->and(Csv::cell(-42))->toBe('-42');
});
