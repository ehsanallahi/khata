<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Database backstops for the document rules. The actions enforce each rule
| first with a domain error; these make the rules hold against raw SQL too,
| as the ledger triggers do for journal entries.
|
|  1. Posted documents are immutable. Once a document leaves draft, only the
|     columns named in its trigger may change (the void or reversal link),
|     it never returns to draft, a void/reversed document never changes
|     again, and none can be deleted. Lines of a posted document are frozen.
|  2. Allocations never exceed either side. A deferred constraint trigger
|     locks both documents, then checks at commit: both sides are posted,
|     share party, currency and control account, and active allocations sum
|     to no more than the target's total or the source's amount. Taking the
|     row locks first means concurrent allocations queue rather than both
|     passing on stale sums.
|  3. Allocations are append-only, except for being marked reversed once.
|  4. Exchange rates are never overwritten (FR-8.3).
*/

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- ── 1. Posted documents are immutable ───────────────────────────
            -- TG_ARGV: the columns that may still change after posting.
            create or replace function document_guard() returns trigger
            language plpgsql as $$
            declare
                v_mutable text[] := array_append(TG_ARGV::text[], 'updated_at');
            begin
                if TG_OP = 'DELETE' then
                    if old.status <> 'draft' then
                        raise exception 'document_not_draft: % % is % and cannot be deleted', TG_TABLE_NAME, old.id, old.status
                            using errcode = 'integrity_constraint_violation';
                    end if;
                    return old;
                end if;

                if old.status = 'draft' then
                    return new;
                end if;

                if new.status = 'draft' then
                    raise exception 'document_not_draft: % % is % and cannot return to draft', TG_TABLE_NAME, old.id, old.status
                        using errcode = 'integrity_constraint_violation';
                end if;

                if old.status in ('void', 'reversed') and new.status <> old.status then
                    raise exception 'document_not_draft: % % is % permanently', TG_TABLE_NAME, old.id, old.status
                        using errcode = 'integrity_constraint_violation';
                end if;

                if (to_jsonb(old) - v_mutable) <> (to_jsonb(new) - v_mutable) then
                    raise exception 'document_not_draft: % % is % and cannot be changed', TG_TABLE_NAME, old.id, old.status
                        using errcode = 'integrity_constraint_violation';
                end if;

                return new;
            end;
            $$;

            -- TG_ARGV: parent table, foreign key column.
            create or replace function document_lines_guard() returns trigger
            language plpgsql as $$
            declare
                v_parent bigint;
                v_status text;
            begin
                foreach v_parent in array array_remove(array[
                    case when TG_OP <> 'INSERT' then (to_jsonb(old) ->> TG_ARGV[1])::bigint end,
                    case when TG_OP <> 'DELETE' then (to_jsonb(new) ->> TG_ARGV[1])::bigint end
                ], null) loop
                    execute format('select status from %I where id = $1', TG_ARGV[0]) into v_status using v_parent;

                    if v_status is distinct from 'draft' and v_status is not null then
                        raise exception 'document_not_draft: % % is %; its lines cannot change', TG_ARGV[0], v_parent, v_status
                            using errcode = 'integrity_constraint_violation';
                    end if;
                end loop;

                return coalesce(new, old);
            end;
            $$;

            create trigger invoices_guard before update or delete on invoices
                for each row execute function document_guard('status', 'voided_at', 'void_entry_id', 'sent_at');
            create trigger credit_notes_guard before update or delete on credit_notes
                for each row execute function document_guard('status', 'voided_at', 'void_entry_id');
            create trigger bills_guard before update or delete on bills
                for each row execute function document_guard('status', 'voided_at', 'void_entry_id');
            create trigger expenses_guard before update or delete on expenses
                for each row execute function document_guard('status', 'voided_at', 'void_entry_id');
            create trigger payments_guard before update or delete on payments
                for each row execute function document_guard('status', 'reversed_at', 'reversal_entry_id');

            create trigger invoice_lines_guard before insert or update or delete on invoice_lines
                for each row execute function document_lines_guard('invoices', 'invoice_id');
            create trigger credit_note_lines_guard before insert or update or delete on credit_note_lines
                for each row execute function document_lines_guard('credit_notes', 'credit_note_id');
            create trigger bill_lines_guard before insert or update or delete on bill_lines
                for each row execute function document_lines_guard('bills', 'bill_id');
            create trigger expense_lines_guard before insert or update or delete on expense_lines
                for each row execute function document_lines_guard('expenses', 'expense_id');

            -- ── 2. Allocations never exceed either side ─────────────────────
            create or replace function allocation_check() returns trigger
            language plpgsql as $$
            declare
                a allocations;
                t_total bigint; t_status text; t_currency text; t_account bigint; t_party bigint; t_open text;
                s_total bigint; s_status text; s_currency text; s_account bigint; s_party bigint; s_open text;
                v_used bigint;
            begin
                -- Re-read the row: a later statement in the transaction may
                -- have marked it reversed.
                select * into a from allocations where id = new.id;
                if a.reversed_at is not null then
                    return null;
                end if;

                if a.invoice_id is not null then
                    select total_minor, status, currency, control_account_id, customer_id, 'issued'
                        into t_total, t_status, t_currency, t_account, t_party, t_open
                        from invoices where id = a.invoice_id for update;
                    select coalesce(sum(amount_minor), 0) into v_used
                        from allocations where invoice_id = a.invoice_id and reversed_at is null;
                else
                    select total_minor, status, currency, control_account_id, vendor_id, 'approved'
                        into t_total, t_status, t_currency, t_account, t_party, t_open
                        from bills where id = a.bill_id for update;
                    select coalesce(sum(amount_minor), 0) into v_used
                        from allocations where bill_id = a.bill_id and reversed_at is null;
                end if;

                if t_status <> t_open then
                    raise exception 'allocation_target_not_open: allocation % targets a document that is %', a.id, t_status
                        using errcode = 'check_violation';
                end if;
                if v_used > t_total then
                    raise exception 'over_allocated: allocations of % exceed the document total %', v_used, t_total
                        using errcode = 'check_violation';
                end if;

                if a.payment_id is not null then
                    select amount_minor, status, currency, control_account_id, coalesce(customer_id, vendor_id), 'posted'
                        into s_total, s_status, s_currency, s_account, s_party, s_open
                        from payments where id = a.payment_id for update;
                    if (a.invoice_id is not null) <> exists (select 1 from payments where id = a.payment_id and direction = 'received') then
                        raise exception 'allocation_party_mismatch: payment % is in the wrong direction for allocation %', a.payment_id, a.id
                            using errcode = 'check_violation';
                    end if;
                    select coalesce(sum(amount_minor), 0) into v_used
                        from allocations where payment_id = a.payment_id and reversed_at is null;
                else
                    select total_minor, status, currency, control_account_id, customer_id, 'issued'
                        into s_total, s_status, s_currency, s_account, s_party, s_open
                        from credit_notes where id = a.credit_note_id for update;
                    select coalesce(sum(amount_minor), 0) into v_used
                        from allocations where credit_note_id = a.credit_note_id and reversed_at is null;
                end if;

                if s_status <> s_open then
                    raise exception 'allocation_source_not_open: allocation % draws on a document that is %', a.id, s_status
                        using errcode = 'check_violation';
                end if;
                if v_used > s_total then
                    raise exception 'over_allocated: allocations of % exceed the available amount %', v_used, s_total
                        using errcode = 'check_violation';
                end if;
                if t_party <> s_party then
                    raise exception 'allocation_party_mismatch: allocation % joins documents of different parties', a.id
                        using errcode = 'check_violation';
                end if;
                if t_currency <> s_currency then
                    raise exception 'allocation_currency_mismatch: allocation % joins % and %', a.id, t_currency, s_currency
                        using errcode = 'check_violation';
                end if;
                if t_account <> s_account then
                    raise exception 'allocation_account_mismatch: allocation % joins documents on different control accounts', a.id
                        using errcode = 'check_violation';
                end if;

                return null;
            end;
            $$;

            create constraint trigger allocations_within_totals
                after insert on allocations
                deferrable initially deferred
                for each row execute function allocation_check();

            -- ── 3. Allocations are append-only ──────────────────────────────
            create or replace function allocation_guard() returns trigger
            language plpgsql as $$
            begin
                if TG_OP = 'DELETE' then
                    raise exception 'allocation_immutable: allocation % cannot be deleted; reverse its source instead', old.id
                        using errcode = 'integrity_constraint_violation';
                end if;

                if old.reversed_at is not null
                    or new.reversed_at is null
                    or (to_jsonb(old) - array['reversed_at', 'fx_reversal_entry_id']) <> (to_jsonb(new) - array['reversed_at', 'fx_reversal_entry_id'])
                then
                    raise exception 'allocation_immutable: allocation % can only be marked reversed, once', old.id
                        using errcode = 'integrity_constraint_violation';
                end if;

                return new;
            end;
            $$;

            create trigger allocations_guard before update or delete on allocations
                for each row execute function allocation_guard();

            -- ── 4. Exchange rates are never overwritten ─────────────────────
            create or replace function exchange_rates_append_only() returns trigger
            language plpgsql as $$
            begin
                raise exception 'exchange_rate_immutable: exchange rates are never changed or removed; record a new rate instead'
                    using errcode = 'integrity_constraint_violation';
            end;
            $$;

            create trigger exchange_rates_guard before update or delete on exchange_rates
                for each row execute function exchange_rates_append_only();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop trigger if exists exchange_rates_guard on exchange_rates;
            drop trigger if exists allocations_guard on allocations;
            drop trigger if exists allocations_within_totals on allocations;
            drop trigger if exists expense_lines_guard on expense_lines;
            drop trigger if exists bill_lines_guard on bill_lines;
            drop trigger if exists credit_note_lines_guard on credit_note_lines;
            drop trigger if exists invoice_lines_guard on invoice_lines;
            drop trigger if exists payments_guard on payments;
            drop trigger if exists expenses_guard on expenses;
            drop trigger if exists bills_guard on bills;
            drop trigger if exists credit_notes_guard on credit_notes;
            drop trigger if exists invoices_guard on invoices;
            drop function if exists exchange_rates_append_only();
            drop function if exists allocation_guard();
            drop function if exists allocation_check();
            drop function if exists document_lines_guard();
            drop function if exists document_guard();
        SQL);
    }
};
