<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

final class UnknownAccount extends LedgerException
{
    public function __construct(int $accountId)
    {
        parent::__construct(sprintf('Account %d does not exist.', $accountId));
    }

    public function errorCode(): string
    {
        return 'unknown_account';
    }
}
