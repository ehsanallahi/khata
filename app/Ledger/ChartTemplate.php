<?php

declare(strict_types=1);

namespace App\Ledger;

use RaviStack\Ledger\Account\AccountType;

/**
 * The default chart of accounts seeded for a new tenant (FR-1.1). Codes in
 * standard ranges: 1000 assets, 2000 liabilities, 3000 equity, 4000 income,
 * 5000 expenses. Header accounts (no postings, only children) are marked
 * non-postable. Subtypes mark the system accounts other modules look up.
 */
final class ChartTemplate
{
    /**
     * Subtypes of the accounts other modules post to by role. At most one of
     * each per tenant (a partial unique index); they cannot be archived,
     * deleted or retyped.
     */
    public const array SYSTEM_SUBTYPES = [
        'accounts_receivable',
        'accounts_payable',
        'tax_payable',
        'tax_recoverable',
        'retained_earnings',
        'fx_gain_loss',
        'fx_unrealised',
    ];

    /**
     * Parents always precede their children.
     *
     * @return list<array{code: string, name: string, type: AccountType, parent: ?string, postable: bool, subtype: ?string}>
     */
    public static function default(): array
    {
        $a = AccountType::Asset;
        $l = AccountType::Liability;
        $e = AccountType::Equity;
        $i = AccountType::Income;
        $x = AccountType::Expense;

        return array_values(array_map(
            static fn (array $row): array => [
                'code' => $row[0],
                'name' => $row[1],
                'type' => $row[2],
                'parent' => $row[3],
                'postable' => $row[4],
                'subtype' => $row[5] ?? null,
            ],
            [
                ['1000', 'Assets', $a, null, false],
                ['1100', 'Current assets', $a, '1000', false],
                ['1110', 'Cash on hand', $a, '1100', true, 'cash'],
                ['1120', 'Bank — operating account', $a, '1100', true, 'bank'],
                ['1200', 'Accounts receivable', $a, '1100', true, 'accounts_receivable'],
                ['1300', 'Tax recoverable', $a, '1100', true, 'tax_recoverable'],
                ['1400', 'Prepaid expenses', $a, '1100', true],
                ['1500', 'Non-current assets', $a, '1000', false],
                ['1510', 'Office equipment', $a, '1500', true],
                ['1520', 'Accumulated depreciation', $a, '1500', true],

                ['2000', 'Liabilities', $l, null, false],
                ['2100', 'Current liabilities', $l, '2000', false],
                ['2110', 'Accounts payable', $l, '2100', true, 'accounts_payable'],
                ['2120', 'Tax payable', $l, '2100', true, 'tax_payable'],
                ['2130', 'Accrued liabilities', $l, '2100', true],
                ['2140', 'Customer credits', $l, '2100', true],
                ['2500', 'Long-term loans', $l, '2000', true],

                ['3000', 'Equity', $e, null, false],
                ['3100', "Owner's capital", $e, '3000', true],
                ['3200', 'Retained earnings', $e, '3000', true, 'retained_earnings'],
                ['3300', 'Owner drawings', $e, '3000', true],

                ['4000', 'Income', $i, null, false],
                ['4100', 'Sales', $i, '4000', true],
                ['4200', 'Services', $i, '4000', true],
                ['4900', 'Other income', $i, '4000', false],
                ['4910', 'Foreign exchange gain/loss', $i, '4900', true, 'fx_gain_loss'],
                ['4920', 'Interest income', $i, '4900', true],
                ['4930', 'Unrealised FX gain/loss', $i, '4900', true, 'fx_unrealised'],

                ['5000', 'Expenses', $x, null, false],
                ['5100', 'Cost of goods sold', $x, '5000', true],
                ['5200', 'Rent', $x, '5000', true],
                ['5300', 'Salaries and wages', $x, '5000', true],
                ['5400', 'Utilities', $x, '5000', true],
                ['5500', 'Office supplies', $x, '5000', true],
                ['5600', 'Bank charges', $x, '5000', true],
                ['5700', 'Professional fees', $x, '5000', true],
                ['5800', 'Travel', $x, '5000', true],
                ['5900', 'Depreciation', $x, '5000', true],
            ],
        ));
    }
}
