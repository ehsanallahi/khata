<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Account;

/**
 * The five account types. Type fixes the normal balance: assets and expenses
 * are debit-normal, the rest credit-normal (SRS §3).
 */
enum AccountType: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Income = 'income';
    case Expense = 'expense';

    public function normalSide(): Side
    {
        return match ($this) {
            self::Asset, self::Expense => Side::Debit,
            self::Liability, self::Equity, self::Income => Side::Credit,
        };
    }

    /**
     * Income and expense balances close to retained earnings at year end;
     * the rest carry forward.
     */
    public function isTemporary(): bool
    {
        return $this === self::Income || $this === self::Expense;
    }
}
