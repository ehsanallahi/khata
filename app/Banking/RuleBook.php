<?php

declare(strict_types=1);

namespace App\Banking;

use App\Models\BankRule;
use App\Models\BankStatementLine;
use Illuminate\Support\Collection;

/**
 * Applies bank rules to statement lines (FR-6.5). A rule only proposes an
 * entry: the target account and description. Posting it is the user's
 * confirmation, through MatchStatementLine with a remainder.
 */
final class RuleBook
{
    /** @var Collection<int, BankRule> */
    private Collection $rules;

    public function __construct(int $bankAccountId)
    {
        $this->rules = BankRule::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('bank_account_id')->orWhere('bank_account_id', $bankAccountId))
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
    }

    public function first(BankStatementLine $line): ?BankRule
    {
        return $this->rules->first(static fn (BankRule $rule): bool => $rule->matches($line));
    }
}
