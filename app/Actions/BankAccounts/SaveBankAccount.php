<?php

declare(strict_types=1);

namespace App\Actions\BankAccounts;

use App\Actions\Records\SaveRecord;
use App\Exceptions\BankAccountReconciled;
use App\Exceptions\InvalidBankAccount;
use App\Exceptions\PartyInUse;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Reconciliation;
use RaviStack\Ledger\Account\AccountType;

/**
 * Create or update a bank or cash account. It must sit on a postable asset
 * account whose currency, if the account is restricted to one, matches.
 * The ledger account and currency are fixed once payments, expenses or
 * statements use it; the opening balance and reconcile_from date once it
 * has a reconciliation, since every reconciliation's opening balance
 * follows from them.
 */
final readonly class SaveBankAccount
{
    public function __construct(private SaveRecord $save) {}

    /**
     * @param  array{name?: string, account_id?: int, currency?: string, is_archived?: bool, opening_balance_minor?: int, reconcile_from?: string|null}  $attributes
     */
    public function execute(?BankAccount $bankAccount, array $attributes): BankAccount
    {
        return $this->save->execute($bankAccount ?? new BankAccount, $attributes, function (BankAccount $bank): void {
            if ($bank->exists && $bank->isDirty(['account_id', 'currency']) && self::inUse($bank->id)) {
                throw new PartyInUse('The bank account has payments, expenses or statements, so its ledger account and currency cannot change.');
            }

            if ($bank->exists && $bank->isDirty(['opening_balance_minor', 'reconcile_from'])
                && Reconciliation::query()->where('bank_account_id', $bank->id)->exists()) {
                throw new BankAccountReconciled;
            }

            $account = Account::query()->findOrFail($bank->account_id);

            if ($account->type !== AccountType::Asset || ! $account->is_postable || $account->is_archived) {
                throw new InvalidBankAccount('A bank account must sit on an active, postable asset account.');
            }

            if ($account->currency !== null && $account->currency !== $bank->currency) {
                throw new InvalidBankAccount("Ledger account {$account->code} only accepts {$account->currency}.");
            }
        });
    }

    private static function inUse(int $bankAccountId): bool
    {
        return Payment::query()->where('bank_account_id', $bankAccountId)->exists()
            || Expense::query()->where('bank_account_id', $bankAccountId)->exists()
            || BankStatement::query()->where('bank_account_id', $bankAccountId)->exists();
    }
}
