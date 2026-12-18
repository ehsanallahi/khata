<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

final class AccountArchived extends LedgerException
{
    public function __construct(int $accountId)
    {
        parent::__construct(sprintf('Account %d is archived and accepts no new postings.', $accountId));
    }

    public function errorCode(): string
    {
        return 'account_archived';
    }
}
