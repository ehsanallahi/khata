<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

final class AccountNotPostable extends LedgerException
{
    public function __construct(int $accountId)
    {
        parent::__construct(sprintf('Account %d is a parent account; post to one of its children.', $accountId));
    }

    public function errorCode(): string
    {
        return 'account_not_postable';
    }
}
