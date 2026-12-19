<?php

declare(strict_types=1);

namespace App\Ledger\Queries;

use App\Models\Account;
use RaviStack\Ledger\Money\Money;

/**
 * One account in the chart with its derived balance: posted lines on it and
 * everything below it, signed the way an accountant reads the account type.
 */
final readonly class AccountNode
{
    /**
     * @param  list<AccountNode>|null  $children  null when the subtree was not built
     */
    public function __construct(
        public Account $account,
        public Money $balance,
        public int $depth,
        public bool $hasChildren,
        public bool $isSystem,
        public ?array $children = null,
    ) {}

    /**
     * FR-1.3: postable only when flagged so and childless.
     */
    public function postable(): bool
    {
        return $this->account->is_postable && ! $this->hasChildren;
    }
}
