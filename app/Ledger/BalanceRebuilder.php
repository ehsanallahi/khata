<?php

declare(strict_types=1);

namespace App\Ledger;

use Illuminate\Support\Facades\DB;

/**
 * Recomputes account_period_balances from posted journal lines, and reports
 * where the stored table disagrees (SRS §3 "Posting", FR-9.3).
 *
 * Works on the tables directly, across tenants or for one, with no tenant
 * context: it is console tooling, not a request path.
 */
final class BalanceRebuilder
{
    /**
     * The balances the journal implies, as SQL. Columns: tenant_id,
     * account_id, period_id, opening_minor, debit_minor, credit_minor,
     * closing_minor.
     */
    private const string EXPECTED = <<<'SQL'
        select m.tenant_id, m.account_id, m.period_id,
               sum(m.debit - m.credit) over w - (m.debit - m.credit) as opening_minor,
               m.debit as debit_minor,
               m.credit as credit_minor,
               sum(m.debit - m.credit) over w as closing_minor
          from (
                select l.tenant_id, l.account_id, e.period_id,
                       sum(l.base_debit_minor) as debit, sum(l.base_credit_minor) as credit
                  from journal_lines l
                  join journal_entries e on e.id = l.journal_entry_id
                 where e.status = 'posted' and (cast(? as bigint) is null or l.tenant_id = ?)
                 group by l.tenant_id, l.account_id, e.period_id
               ) m
          join periods p on p.id = m.period_id
        window w as (partition by m.tenant_id, m.account_id order by p.starts_on)
        SQL;

    /**
     * Rows where the stored table differs from the journal, including rows
     * missing on either side.
     *
     * @return list<object{tenant_id: int, account_id: int, period_id: int, expected_closing: int|null, stored_closing: int|null}>
     */
    public function drift(?int $tenantId = null): array
    {
        /** @var list<object{tenant_id: int, account_id: int, period_id: int, expected_closing: int|null, stored_closing: int|null}> */
        return DB::select(
            'with expected as ('.self::EXPECTED.'), stored as (
                select * from account_period_balances where cast(? as bigint) is null or tenant_id = ?
            )
            select coalesce(x.tenant_id, s.tenant_id) as tenant_id,
                   coalesce(x.account_id, s.account_id) as account_id,
                   coalesce(x.period_id, s.period_id) as period_id,
                   x.closing_minor as expected_closing,
                   s.closing_minor as stored_closing
              from expected x
              full outer join stored s
                on s.tenant_id = x.tenant_id and s.account_id = x.account_id and s.period_id = x.period_id
             where x.tenant_id is null or s.tenant_id is null
                or (x.opening_minor, x.debit_minor, x.credit_minor, x.closing_minor)
                   is distinct from (s.opening_minor, s.debit_minor, s.credit_minor, s.closing_minor)
             order by 1, 2, 3',
            [$tenantId, $tenantId, $tenantId, $tenantId],
        );
    }

    /**
     * Replace the stored table with what the journal implies. Returns the
     * number of rows written. Call inside a transaction
     * (RebuildAccountBalances does).
     */
    public function rebuild(?int $tenantId = null): int
    {
        DB::delete(
            'delete from account_period_balances where cast(? as bigint) is null or tenant_id = ?',
            [$tenantId, $tenantId],
        );

        return DB::affectingStatement(
            'insert into account_period_balances
                (tenant_id, account_id, period_id, opening_minor, debit_minor, credit_minor, closing_minor) '
            .self::EXPECTED,
            [$tenantId, $tenantId],
        );
    }
}
