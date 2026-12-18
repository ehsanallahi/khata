<?php

declare(strict_types=1);

namespace App\Ledger;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Folds one posted entry into account_period_balances.
 *
 * Rows exist only for (account, period) pairs with movement. A row's opening
 * is the closing of the account's latest earlier row. Posting into period P:
 *
 *   1. ensure a row for P exists, opening from the latest earlier closing;
 *   2. add the entry's debits and credits to P;
 *   3. shift opening and closing of every later row by the same net amount.
 *
 * Step 3 is what makes back-dated postings correct. The accounts involved are
 * locked first, so two postings touching one account cannot interleave
 * steps 1–3 and leave a later opening stale.
 *
 * This table is a cache. Correctness lives in the journal; BalanceRebuilder
 * recomputes the table from it and reports any drift.
 */
final class BalanceProjector
{
    public function apply(int $tenantId, int $entryId): void
    {
        $period = DB::selectOne(
            <<<'SQL'
                select p.id, p.starts_on
                  from journal_entries e
                  join periods p on p.id = e.period_id and p.tenant_id = e.tenant_id
                 where e.id = ? and e.tenant_id = ? and e.status = 'posted'
                SQL,
            [$entryId, $tenantId],
        ) ?? throw new LogicException("Entry {$entryId} is not a posted entry of tenant {$tenantId}.");

        /** @var list<object{account_id: int|string, debit: int|string, credit: int|string}> $movements */
        $movements = DB::select(
            <<<'SQL'
                select account_id, sum(base_debit_minor) as debit, sum(base_credit_minor) as credit
                  from journal_lines
                 where journal_entry_id = ? and tenant_id = ?
                 group by account_id
                 order by account_id
                SQL,
            [$entryId, $tenantId],
        );

        // Lock in id order so concurrent postings cannot deadlock. FOR NO KEY
        // UPDATE leaves foreign-key checks on these rows unblocked.
        DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', array_map(static fn (object $m): int => (int) $m->account_id, $movements))
            ->orderBy('id')
            ->lock('for no key update')
            ->pluck('id');

        foreach ($movements as $movement) {
            $this->applyMovement($tenantId, (int) $movement->account_id, (int) $period->id, (string) $period->starts_on, (int) $movement->debit, (int) $movement->credit);
        }
    }

    private function applyMovement(int $tenantId, int $accountId, int $periodId, string $periodStart, int $debit, int $credit): void
    {
        DB::insert(
            <<<'SQL'
                insert into account_period_balances
                       (tenant_id, account_id, period_id, opening_minor, debit_minor, credit_minor, closing_minor)
                select ?, ?, ?, o.closing, 0, 0, o.closing
                  from (select coalesce((
                            select b.closing_minor
                              from account_period_balances b
                              join periods p on p.id = b.period_id
                             where b.tenant_id = ? and b.account_id = ? and p.starts_on < ?
                             order by p.starts_on desc
                             limit 1
                        ), 0) as closing) o
                on conflict (tenant_id, account_id, period_id) do nothing
                SQL,
            [$tenantId, $accountId, $periodId, $tenantId, $accountId, $periodStart],
        );

        DB::update(
            <<<'SQL'
                update account_period_balances
                   set debit_minor = debit_minor + ?,
                       credit_minor = credit_minor + ?,
                       closing_minor = closing_minor + ? - ?
                 where tenant_id = ? and account_id = ? and period_id = ?
                SQL,
            [$debit, $credit, $debit, $credit, $tenantId, $accountId, $periodId],
        );

        DB::update(
            <<<'SQL'
                update account_period_balances b
                   set opening_minor = b.opening_minor + ?,
                       closing_minor = b.closing_minor + ?
                  from periods p
                 where p.id = b.period_id
                   and b.tenant_id = ? and b.account_id = ? and p.starts_on > ?
                SQL,
            [$debit - $credit, $debit - $credit, $tenantId, $accountId, $periodStart],
        );
    }
}
