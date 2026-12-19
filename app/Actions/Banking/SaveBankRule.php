<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Actions\Records\SaveRecord;
use App\Exceptions\InvalidMatch;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankRule;

/**
 * Create or update a bank rule (FR-6.5). Its target must be an active,
 * postable account that is not itself a bank account's ledger account: a
 * rule categorises money, it does not move it between banks.
 */
final readonly class SaveBankRule
{
    public function __construct(private SaveRecord $save) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(?BankRule $rule, array $attributes): BankRule
    {
        return $this->save->execute($rule ?? new BankRule, $attributes, function (BankRule $rule): void {
            $target = Account::query()->find($rule->target_account_id);

            if ($target === null || ! $target->is_postable || $target->is_archived
                || BankAccount::query()->where('account_id', $target->id)->exists()) {
                throw new InvalidMatch('A bank rule needs an active, postable target account that is not a bank account.');
            }
        });
    }
}
