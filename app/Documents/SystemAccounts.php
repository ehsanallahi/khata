<?php

declare(strict_types=1);

namespace App\Documents;

use App\Exceptions\SystemAccountMissing;
use App\Models\Account;

/**
 * Finds the accounts documents post to by default, by their system subtype
 * (at most one of each per tenant; see the partial unique index on accounts).
 */
final class SystemAccounts
{
    public const string RECEIVABLE = 'accounts_receivable';

    public const string PAYABLE = 'accounts_payable';

    public const string TAX_PAYABLE = 'tax_payable';

    public const string TAX_RECOVERABLE = 'tax_recoverable';

    public const string FX_GAIN_LOSS = 'fx_gain_loss';

    public const string RETAINED_EARNINGS = 'retained_earnings';

    public const string FX_UNREALISED = 'fx_unrealised';

    /** @var array<string, int> */
    private array $cache = [];

    public function id(string $subtype): int
    {
        if (isset($this->cache[$subtype])) {
            return $this->cache[$subtype];
        }

        $id = Account::query()->where('subtype', $subtype)->value('id');

        if (! is_int($id)) {
            throw new SystemAccountMissing("The chart of accounts has no {$subtype} account.");
        }

        return $this->cache[$subtype] = $id;
    }
}
