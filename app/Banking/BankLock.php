<?php

declare(strict_types=1);

namespace App\Banking;

use App\Models\BankAccount;

/**
 * The lock order for banking writes: the bank account row first, FOR
 * UPDATE. Every action that imports, matches, unmatches, excludes, starts,
 * finalises or unlocks takes it, so work on one bank account runs one at a
 * time and a match can never race a finalise. A journal line belongs to one
 * bank account (bank_accounts.account_id is unique), so this also serialises
 * every attempt to match the same journal line.
 *
 * Call inside the action's transaction.
 */
final class BankLock
{
    public static function lock(int $bankAccountId): BankAccount
    {
        return BankAccount::query()->lockForUpdate()->findOrFail($bankAccountId);
    }
}
