<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| The ledger invariants, enforced in PostgreSQL so they hold even against raw
| SQL or a bug in the application (SRS §3, §6 "Data integrity").
|
|  1. Balance       — deferred constraint triggers: at commit, every posted
|                     entry has ≥ 2 lines and balances in base currency (and
|                     in transaction currency when all lines share one).
|  2. Immutability  — a posted entry and its lines cannot be updated or
|                     deleted, and no line can be added to a posted entry.
|  3. Periods       — an entry can only become posted into an open period
|                     that contains its date; a locked period never unlocks.
|
| Each error message starts with the same stable code the application uses,
| e.g. "unbalanced_entry: ...".
|
| The posting flow these triggers expect — insert the entry as a draft,
| insert its lines, then flip it to posted — is the one the Poster follows.
*/

return new class extends Migration
{
    public function up(): void
    {
        // ── 1. Balance ──────────────────────────────────────────────────────

        DB::unprepared(<<<'SQL'
            create or replace function ledger_assert_entry_balanced(p_entry_id bigint) returns void
            language plpgsql as $$
            declare
                v_status text;
                v_lines integer;
                v_currencies integer;
                v_debit numeric;
                v_credit numeric;
                v_base_debit numeric;
                v_base_credit numeric;
            begin
                select status into v_status from journal_entries where id = p_entry_id;

                -- Deleted (draft) entries and drafts are not checked.
                if v_status is distinct from 'posted' then
                    return;
                end if;

                select count(*), count(distinct currency),
                       coalesce(sum(debit_minor), 0), coalesce(sum(credit_minor), 0),
                       coalesce(sum(base_debit_minor), 0), coalesce(sum(base_credit_minor), 0)
                  into v_lines, v_currencies, v_debit, v_credit, v_base_debit, v_base_credit
                  from journal_lines
                 where journal_entry_id = p_entry_id;

                if v_lines < 2 then
                    raise exception 'too_few_lines: posted entry % has % line(s)', p_entry_id, v_lines
                        using errcode = 'check_violation';
                end if;

                if v_base_debit <> v_base_credit then
                    raise exception 'unbalanced_entry: posted entry % base debits % <> base credits %',
                        p_entry_id, v_base_debit, v_base_credit
                        using errcode = 'check_violation';
                end if;

                if v_currencies = 1 and v_debit <> v_credit then
                    raise exception 'unbalanced_entry: posted entry % debits % <> credits %',
                        p_entry_id, v_debit, v_credit
                        using errcode = 'check_violation';
                end if;
            end;
            $$;

            create or replace function ledger_check_entry_balance() returns trigger
            language plpgsql as $$
            begin
                perform ledger_assert_entry_balanced(new.id);
                return null;
            end;
            $$;

            create or replace function ledger_check_line_balance() returns trigger
            language plpgsql as $$
            begin
                if tg_op in ('INSERT', 'UPDATE') then
                    perform ledger_assert_entry_balanced(new.journal_entry_id);
                end if;
                if tg_op in ('UPDATE', 'DELETE') then
                    perform ledger_assert_entry_balanced(old.journal_entry_id);
                end if;
                return null;
            end;
            $$;

            create constraint trigger journal_entries_balanced
                after insert or update on journal_entries
                deferrable initially deferred
                for each row execute function ledger_check_entry_balance();

            create constraint trigger journal_lines_balanced
                after insert or update or delete on journal_lines
                deferrable initially deferred
                for each row execute function ledger_check_line_balance();
        SQL);

        // ── 2. Immutability, 3. Period integrity on posting ────────────────

        DB::unprepared(<<<'SQL'
            create or replace function ledger_guard_entry() returns trigger
            language plpgsql as $$
            declare
                v_period record;
            begin
                if tg_op in ('UPDATE', 'DELETE') and old.status = 'posted' then
                    raise exception 'entry_not_draft: journal entry % is posted and cannot be %',
                        old.id, lower(tg_op) || 'd'
                        using errcode = 'integrity_constraint_violation';
                end if;

                if tg_op = 'DELETE' then
                    return old;
                end if;

                if new.status = 'posted' then
                    select status, starts_on, ends_on into v_period
                      from periods
                     where id = new.period_id and tenant_id = new.tenant_id;

                    if not found or v_period.status <> 'open' then
                        raise exception 'period_not_open: cannot post entry % into period % (%)',
                            new.id, new.period_id, coalesce(v_period.status, 'missing')
                            using errcode = 'integrity_constraint_violation';
                    end if;

                    if new.entry_date not between v_period.starts_on and v_period.ends_on then
                        raise exception 'period_not_open: entry % dated % is outside period % (% to %)',
                            new.id, new.entry_date, new.period_id, v_period.starts_on, v_period.ends_on
                            using errcode = 'integrity_constraint_violation';
                    end if;
                end if;

                return new;
            end;
            $$;

            create or replace function ledger_guard_line() returns trigger
            language plpgsql as $$
            begin
                if tg_op in ('INSERT', 'UPDATE') and exists (
                    select 1 from journal_entries where id = new.journal_entry_id and status = 'posted'
                ) then
                    raise exception 'entry_not_draft: journal entry % is posted; its lines cannot change',
                        new.journal_entry_id
                        using errcode = 'integrity_constraint_violation';
                end if;

                if tg_op in ('UPDATE', 'DELETE') and exists (
                    select 1 from journal_entries where id = old.journal_entry_id and status = 'posted'
                ) then
                    raise exception 'entry_not_draft: journal entry % is posted; its lines cannot change',
                        old.journal_entry_id
                        using errcode = 'integrity_constraint_violation';
                end if;

                return coalesce(new, old);
            end;
            $$;

            create trigger journal_entries_guard
                before insert or update or delete on journal_entries
                for each row execute function ledger_guard_entry();

            create trigger journal_lines_guard
                before insert or update or delete on journal_lines
                for each row execute function ledger_guard_line();
        SQL);

        // ── Locked periods never unlock; posted accounts keep their type ───

        DB::unprepared(<<<'SQL'
            create or replace function ledger_guard_period() returns trigger
            language plpgsql as $$
            begin
                if old.status = 'locked' and (
                    tg_op = 'DELETE'
                    or new.status <> 'locked'
                    or new.starts_on <> old.starts_on
                    or new.ends_on <> old.ends_on
                ) then
                    raise exception 'invalid_period_transition: period % is locked permanently', old.id
                        using errcode = 'integrity_constraint_violation';
                end if;

                return coalesce(new, old);
            end;
            $$;

            create trigger periods_guard
                before update or delete on periods
                for each row execute function ledger_guard_period();

            create or replace function ledger_guard_account_type() returns trigger
            language plpgsql as $$
            begin
                if new.type <> old.type and exists (
                    select 1
                      from journal_lines l
                      join journal_entries e on e.id = l.journal_entry_id
                     where l.account_id = old.id and e.status = 'posted'
                ) then
                    raise exception 'account_has_postings: account % has posted lines; its type cannot change', old.id
                        using errcode = 'integrity_constraint_violation';
                end if;

                return new;
            end;
            $$;

            create trigger accounts_guard_type
                before update of type on accounts
                for each row execute function ledger_guard_account_type();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop trigger if exists accounts_guard_type on accounts;
            drop trigger if exists periods_guard on periods;
            drop trigger if exists journal_lines_guard on journal_lines;
            drop trigger if exists journal_entries_guard on journal_entries;
            drop trigger if exists journal_lines_balanced on journal_lines;
            drop trigger if exists journal_entries_balanced on journal_entries;
            drop function if exists ledger_guard_account_type();
            drop function if exists ledger_guard_period();
            drop function if exists ledger_guard_line();
            drop function if exists ledger_guard_entry();
            drop function if exists ledger_check_line_balance();
            drop function if exists ledger_check_entry_balance();
            drop function if exists ledger_assert_entry_balanced(bigint);
        SQL);
    }
};
