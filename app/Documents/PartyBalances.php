<?php

declare(strict_types=1);

namespace App\Documents;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * What customers owe and what credit they hold, and the same for vendors,
 * derived from documents and active allocations. Never stored on the party.
 *
 *   outstanding = Σ over posted invoices/bills of (total − allocated)
 *   credit      = Σ over posted payments of (amount − allocated)
 *               + Σ over issued credit notes of (total − allocated)
 *
 * Both are in the party's currency (documents must use it).
 */
final class PartyBalances
{
    /**
     * @param  list<int>  $customerIds
     * @return array<int, array{outstanding: int, credit: int}>
     */
    public static function customers(array $customerIds): array
    {
        return self::compute(
            $customerIds,
            'select d.customer_id as party_id, sum(d.total_minor - coalesce(a.allocated, 0)) as amount
               from invoices d
               left join (select invoice_id, sum(amount_minor) as allocated from allocations
                           where reversed_at is null and invoice_id is not null group by invoice_id) a on a.invoice_id = d.id
              where d.status = \'issued\' and d.tenant_id = ? and d.customer_id in (%s)
              group by d.customer_id',
            'select party_id, sum(amount) as amount from (
                 select p.customer_id as party_id, p.amount_minor - coalesce(a.allocated, 0) as amount
                   from payments p
                   left join (select payment_id, sum(amount_minor) as allocated from allocations
                               where reversed_at is null and payment_id is not null group by payment_id) a on a.payment_id = p.id
                  where p.status = \'posted\' and p.tenant_id = ? and p.customer_id in (%1$s)
                 union all
                 select c.customer_id, c.total_minor - coalesce(a.allocated, 0)
                   from credit_notes c
                   left join (select credit_note_id, sum(amount_minor) as allocated from allocations
                               where reversed_at is null and credit_note_id is not null group by credit_note_id) a on a.credit_note_id = c.id
                  where c.status = \'issued\' and c.tenant_id = ? and c.customer_id in (%1$s)
             ) credit group by party_id',
            creditTenantBindings: 2,
        );
    }

    /**
     * @param  list<int>  $vendorIds
     * @return array<int, array{outstanding: int, credit: int}>
     */
    public static function vendors(array $vendorIds): array
    {
        return self::compute(
            $vendorIds,
            'select d.vendor_id as party_id, sum(d.total_minor - coalesce(a.allocated, 0)) as amount
               from bills d
               left join (select bill_id, sum(amount_minor) as allocated from allocations
                           where reversed_at is null and bill_id is not null group by bill_id) a on a.bill_id = d.id
              where d.status = \'approved\' and d.tenant_id = ? and d.vendor_id in (%s)
              group by d.vendor_id',
            'select p.vendor_id as party_id, sum(p.amount_minor - coalesce(a.allocated, 0)) as amount
               from payments p
               left join (select payment_id, sum(amount_minor) as allocated from allocations
                           where reversed_at is null and payment_id is not null group by payment_id) a on a.payment_id = p.id
              where p.status = \'posted\' and p.tenant_id = ? and p.vendor_id in (%1$s)
              group by p.vendor_id',
            creditTenantBindings: 1,
        );
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{outstanding: int, credit: int}>
     */
    private static function compute(array $ids, string $outstandingSql, string $creditSql, int $creditTenantBindings): array
    {
        if ($ids === []) {
            return [];
        }

        $outstanding = [];
        $credit = [];

        // Ids are bound, never interpolated: one placeholder per id.
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $tenant = app(TenantContext::class)->id();

        foreach (DB::select(sprintf($outstandingSql, $placeholders), [$tenant, ...$ids]) as $row) {
            $outstanding[(int) $row->party_id] = (int) $row->amount;
        }

        $bindings = [];
        for ($i = 0; $i < $creditTenantBindings; $i++) {
            $bindings = [...$bindings, $tenant, ...$ids];
        }

        foreach (DB::select(sprintf($creditSql, $placeholders), $bindings) as $row) {
            $credit[(int) $row->party_id] = (int) $row->amount;
        }

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = ['outstanding' => $outstanding[$id] ?? 0, 'credit' => $credit[$id] ?? 0];
        }

        return $result;
    }
}
