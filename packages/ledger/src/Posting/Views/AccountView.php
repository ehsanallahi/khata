<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Posting\Views;

use RaviStack\Ledger\Money\Currency;

/**
 * What the posting service needs to know about an account.
 *
 * $postable is false for parent accounts (any account with children, or one
 * explicitly marked non-postable). $currency, when set, restricts the account
 * to lines in that currency — a foreign-currency bank account, say.
 */
final readonly class AccountView
{
    public function __construct(
        public int $id,
        public bool $postable,
        public bool $archived,
        public ?Currency $currency = null,
    ) {}
}
