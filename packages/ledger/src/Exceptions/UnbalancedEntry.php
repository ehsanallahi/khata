<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

final class UnbalancedEntry extends LedgerException
{
    public static function inBase(int $debits, int $credits, string $currency): self
    {
        return new self(sprintf(
            'Entry does not balance in base currency %s: debits %d, credits %d (minor units).',
            $currency,
            $debits,
            $credits,
        ));
    }

    public static function inTransactionCurrency(int $debits, int $credits, string $currency): self
    {
        return new self(sprintf(
            'Entry does not balance in %s: debits %d, credits %d (minor units).',
            $currency,
            $debits,
            $credits,
        ));
    }

    public function errorCode(): string
    {
        return 'unbalanced_entry';
    }
}
