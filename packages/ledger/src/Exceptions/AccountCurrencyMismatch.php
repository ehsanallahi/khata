<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

use RaviStack\Ledger\Money\Currency;

final class AccountCurrencyMismatch extends LedgerException
{
    public function __construct(int $accountId, Currency $accountCurrency, Currency $lineCurrency)
    {
        parent::__construct(sprintf('Account %d only accepts %s; the line is in %s.', $accountId, $accountCurrency->code, $lineCurrency->code));
    }

    public function errorCode(): string
    {
        return 'account_currency_mismatch';
    }
}
