<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * §3 Multi-currency: unrealised revaluation posts to its own system account,
 * kept apart from realised FX. New tenants get it from ChartTemplate; this
 * adds it under "Other income" for tenants that already exist, with the
 * audit row an action would have written (FR-8.5). A tenant that already uses
 * code 4930 is skipped and can designate an account later.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            drop index if exists accounts_one_system_subtype;
            create unique index accounts_one_system_subtype on accounts (tenant_id, subtype)
            where subtype in ('accounts_receivable', 'accounts_payable', 'tax_payable',
                              'tax_recoverable', 'retained_earnings', 'fx_gain_loss', 'fx_unrealised');

            with created as (
                insert into accounts (tenant_id, parent_id, code, name, type, subtype, currency, is_postable, is_archived, created_at, updated_at)
                select p.tenant_id, p.id, '4930', 'Unrealised FX gain/loss', 'income', 'fx_unrealised', null, true, false, now(), now()
                from accounts p
                where p.code = '4900'
                  and not exists (
                      select 1 from accounts a
                      where a.tenant_id = p.tenant_id and (a.code = '4930' or a.subtype = 'fx_unrealised')
                  )
                returning id, tenant_id, parent_id
            )
            insert into audit_logs (tenant_id, user_id, event, auditable_type, auditable_id, before, after, created_at)
            select tenant_id, null, 'created', 'accounts', id, null,
                   jsonb_build_object('code', '4930', 'name', 'Unrealised FX gain/loss', 'type', 'income',
                                      'subtype', 'fx_unrealised', 'parent_id', parent_id, 'currency', null,
                                      'is_postable', true, 'is_archived', false),
                   now()
            from created;
            SQL);
    }

    public function down(): void
    {
        // Accounts and audit rows are history; only the index is put back.
        DB::unprepared(<<<'SQL'
            drop index if exists accounts_one_system_subtype;
            create unique index accounts_one_system_subtype on accounts (tenant_id, subtype)
            where subtype in ('accounts_receivable', 'accounts_payable', 'tax_payable',
                              'tax_recoverable', 'retained_earnings', 'fx_gain_loss');
            SQL);
    }
};
