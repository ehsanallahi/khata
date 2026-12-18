<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

use RaviStack\Ledger\Money\Currency;

final class CurrencyMismatch extends LedgerException
{
    public function __construct(Currency $expected, Currency $actual)
    {
        parent::__construct(sprintf('Expected an amount in %s, got %s.', $expected->code, $actual->code));
    }

    public function errorCode(): string
    {
        return 'currency_mismatch';
    }
}
