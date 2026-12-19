<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Database backstops for reconciliation (FR-6). The actions enforce each rule
| first with a domain error; these make the rules hold against raw SQL too.
|
|  1. A statement line agrees with its matches. Checked at commit, for every
|     line touched: a matched line's active matches sum exactly to its
|     amount, an unmatched or excluded line has none, and every matched
|     journal line is a posted, unreversed line on the bank's ledger account,
|     in the bank's currency, dated on or after reconcile_from.
|  2. Matches are append-only: a match can only be marked unmatched, once,
|     and never on a line inside a finalised reconciliation.
|  3. Statement lines are immutable except for their status and their
|     reconciliation stamp, and a stamped line changes only by unstamping
|     (unlock). Stamping needs an open reconciliation of the same account
|     that covers the line's date.
|  4. A finalised reconciliation is frozen; it can only be unlocked. An open
|     one can be deleted; a finalised one cannot.
|  5. Finalising is checked at commit: every line up to the statement date is
|     stamped, the difference is zero, the opening balance continues the
|     previous reconciliation, and no later reconciliation is finalised.
|  6. An entry with a matched bank line cannot be reversed.
*/

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- ── 1. A statement line agrees with its matches ─────────────────
            create or replace function bank_line_check_one(p_line_id bigint) returns void
            language plpgsql as $$
            declare
                l bank_statement_lines;
                b bank_accounts;
                v_count integer;
                v_sum bigint;
                v_bad bigint;
            begin
                select * into l from bank_statement_lines where id = p_line_id;
                if not found then
                    return;
                end if;
                select * into b from bank_accounts where id = l.bank_account_id;

                select count(*), coalesce(sum(jl.debit_minor - jl.credit_minor), 0)
                    into v_count, v_sum
                    from bank_matches m
                    join journal_lines jl on jl.id = m.journal_line_id
                    where m.bank_statement_line_id = l.id and m.unmatched_at is null;

                if l.status = 'matched' then
                    if v_count = 0 or v_sum <> l.amount_minor then
                        raise exception 'match_amount_mismatch: statement line % is % but its matches sum to % across % lines', l.id, l.amount_minor, v_sum, v_count
                            using errcode = 'check_violation';
                    end if;
                elsif v_count > 0 then
                    raise exception 'invalid_match: statement line % is % but has % active matches', l.id, l.status, v_count
                        using errcode = 'check_violation';
                end if;

                select m.journal_line_id into v_bad
                    from bank_matches m
                    join journal_lines jl on jl.id = m.journal_line_id
                    join journal_entries je on je.id = jl.journal_entry_id
                    where m.bank_statement_line_id = l.id and m.unmatched_at is null
                      and (
                        jl.account_id <> b.account_id
                        or jl.currency <> b.currency
                        or je.status <> 'posted'
                        or je.reversed_entry_id is not null
                        or exists (select 1 from journal_entries r where r.reversed_entry_id = je.id and r.status = 'posted')
                        or (b.reconcile_from is not null and je.entry_date < b.reconcile_from)
                      )
                    limit 1;

                if v_bad is not null then
                    raise exception 'invalid_match: journal line % cannot clear against bank account %', v_bad, b.id
                        using errcode = 'check_violation';
                end if;
            end;
            $$;

            create or replace function bank_lines_check() returns trigger
            language plpgsql as $$
            begin
                perform bank_line_check_one(new.id);
                return null;
            end;
            $$;

            create or replace function bank_matches_check() returns trigger
            language plpgsql as $$
            begin
                perform bank_line_check_one(new.bank_statement_line_id);
                return null;
            end;
            $$;

            create constraint trigger bank_statement_lines_consistent
                after insert or update on bank_statement_lines
                deferrable initially deferred
                for each row execute function bank_lines_check();

            create constraint trigger bank_matches_consistent
                after insert or update on bank_matches
                deferrable initially deferred
                for each row execute function bank_matches_check();

            -- ── 2. Matches are append-only ──────────────────────────────────
            create or replace function bank_matches_guard() returns trigger
            language plpgsql as $$
            declare
                v_stamped bigint;
            begin
                if TG_OP = 'DELETE' then
                    raise exception 'match_immutable: match % cannot be deleted; unmatch it instead', old.id
                        using errcode = 'integrity_constraint_violation';
                end if;

                if TG_OP = 'UPDATE' and (
                    old.unmatched_at is not null
                    or new.unmatched_at is null
                    or (to_jsonb(old) - array['unmatched_at', 'unmatched_by']) <> (to_jsonb(new) - array['unmatched_at', 'unmatched_by'])
                ) then
                    raise exception 'match_immutable: match % can only be marked unmatched, once', old.id
                        using errcode = 'integrity_constraint_violation';
                end if;

                select reconciliation_id into v_stamped from bank_statement_lines where id = new.bank_statement_line_id;
                if v_stamped is not null then
                    raise exception 'statement_line_reconciled: statement line % is in finalised reconciliation %', new.bank_statement_line_id, v_stamped
                        using errcode = 'integrity_constraint_violation';
                end if;

                return new;
            end;
            $$;

            create trigger bank_matches_guard before insert or update or delete on bank_matches
                for each row execute function bank_matches_guard();

            -- ── 3. Statement lines change only by status and stamp ──────────
            create or replace function bank_statement_lines_guard() returns trigger
            language plpgsql as $$
            declare
                r reconciliations;
            begin
                if TG_OP = 'DELETE' then
                    if old.reconciliation_id is not null or old.status <> 'unmatched' then
                        raise exception 'statement_in_use: statement line % is % and cannot be deleted', old.id, old.status
                            using errcode = 'integrity_constraint_violation';
                    end if;
                    return old;
                end if;

                if (to_jsonb(old) - array['status', 'reconciliation_id']) <> (to_jsonb(new) - array['status', 'reconciliation_id']) then
                    raise exception 'statement_line_immutable: statement line % can only change its status', old.id
                        using errcode = 'integrity_constraint_violation';
                end if;

                if old.reconciliation_id is not null then
                    -- Only unstamping, by an unlocked (open) reconciliation.
                    select * into r from reconciliations where id = old.reconciliation_id;
                    if new.reconciliation_id is not null or new.status <> old.status or r.status <> 'open' then
                        raise exception 'statement_line_reconciled: statement line % is in finalised reconciliation %', old.id, old.reconciliation_id
                            using errcode = 'integrity_constraint_violation';
                    end if;
                    return new;
                end if;

                if new.reconciliation_id is not null then
                    select * into r from reconciliations where id = new.reconciliation_id;
                    if r.status <> 'open' or new.transaction_date > r.statement_date then
                        raise exception 'statement_line_reconciled: statement line % cannot be stamped with reconciliation %', old.id, new.reconciliation_id
                            using errcode = 'integrity_constraint_violation';
                    end if;
                end if;

                return new;
            end;
            $$;

            create trigger bank_statement_lines_guard before update or delete on bank_statement_lines
                for each row execute function bank_statement_lines_guard();

            -- ── 4. A finalised reconciliation is frozen ─────────────────────
            create or replace function reconciliations_guard() returns trigger
            language plpgsql as $$
            begin
                if TG_OP = 'DELETE' then
                    if old.status <> 'open' then
                        raise exception 'reconciliation_finalised: reconciliation % is finalised and cannot be deleted', old.id
                            using errcode = 'integrity_constraint_violation';
                    end if;
                    return old;
                end if;

                if new.bank_account_id <> old.bank_account_id or new.opening_balance_minor <> old.opening_balance_minor then
                    raise exception 'reconciliation_immutable: reconciliation % cannot change its bank account or opening balance', old.id
                        using errcode = 'integrity_constraint_violation';
                end if;

                if old.status = 'finalised' then
                    if new.status <> 'open'
                        or new.statement_date <> old.statement_date
                        or new.closing_balance_minor <> old.closing_balance_minor then
                        raise exception 'reconciliation_finalised: reconciliation % is finalised; unlock it first', old.id
                            using errcode = 'integrity_constraint_violation';
                    end if;
                end if;

                return new;
            end;
            $$;

            create trigger reconciliations_guard before update or delete on reconciliations
                for each row execute function reconciliations_guard();

            -- ── 5. Finalising balances to zero ──────────────────────────────
            create or replace function reconciliations_finalised_check() returns trigger
            language plpgsql as $$
            declare
                r reconciliations;
                b bank_accounts;
                v_unstamped integer;
                v_cleared bigint;
                v_previous reconciliations;
                v_expected_opening bigint;
            begin
                select * into r from reconciliations where id = new.id;
                if r.status <> 'finalised' then
                    return null;
                end if;
                select * into b from bank_accounts where id = r.bank_account_id;

                select count(*) into v_unstamped from bank_statement_lines
                    where bank_account_id = r.bank_account_id and reconciliation_id is null
                      and transaction_date <= r.statement_date;
                if v_unstamped > 0 then
                    raise exception 'reconciliation_incomplete: % statement lines up to % are not in reconciliation %', v_unstamped, r.statement_date, r.id
                        using errcode = 'check_violation';
                end if;

                select coalesce(sum(amount_minor), 0) into v_cleared from bank_statement_lines
                    where reconciliation_id = r.id and status = 'matched';
                if r.closing_balance_minor - r.opening_balance_minor - v_cleared <> 0 then
                    raise exception 'reconciliation_not_balanced: reconciliation % is out by %', r.id, r.closing_balance_minor - r.opening_balance_minor - v_cleared
                        using errcode = 'check_violation';
                end if;

                if exists (select 1 from reconciliations o
                           where o.bank_account_id = r.bank_account_id and o.id <> r.id
                             and o.status = 'finalised' and o.statement_date >= r.statement_date) then
                    raise exception 'reconciliation_not_latest: a reconciliation of bank account % on or after % is already finalised', r.bank_account_id, r.statement_date
                        using errcode = 'check_violation';
                end if;

                select * into v_previous from reconciliations o
                    where o.bank_account_id = r.bank_account_id and o.id <> r.id and o.status = 'finalised'
                    order by o.statement_date desc limit 1;
                v_expected_opening := case when v_previous.id is null then b.opening_balance_minor else v_previous.closing_balance_minor end;
                if r.opening_balance_minor <> v_expected_opening then
                    raise exception 'reconciliation_not_balanced: reconciliation % opens at % but the previous closing is %', r.id, r.opening_balance_minor, v_expected_opening
                        using errcode = 'check_violation';
                end if;

                return null;
            end;
            $$;

            create constraint trigger reconciliations_finalised_balanced
                after update on reconciliations
                deferrable initially deferred
                for each row execute function reconciliations_finalised_check();

            -- ── 6. A matched entry cannot be reversed ───────────────────────
            create or replace function journal_entries_matched_reversal_guard() returns trigger
            language plpgsql as $$
            begin
                if new.status = 'posted' and new.reversed_entry_id is not null and exists (
                    select 1 from bank_matches m
                    join journal_lines jl on jl.id = m.journal_line_id
                    where jl.journal_entry_id = new.reversed_entry_id and m.unmatched_at is null
                ) then
                    raise exception 'entry_matched: entry % has a bank line matched to a statement; unmatch it before reversing', new.reversed_entry_id
                        using errcode = 'integrity_constraint_violation';
                end if;

                return new;
            end;
            $$;

            create trigger journal_entries_matched_reversal_guard
                after insert or update of status on journal_entries
                for each row execute function journal_entries_matched_reversal_guard();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop trigger if exists journal_entries_matched_reversal_guard on journal_entries;
            drop trigger if exists reconciliations_finalised_balanced on reconciliations;
            drop trigger if exists reconciliations_guard on reconciliations;
            drop trigger if exists bank_statement_lines_guard on bank_statement_lines;
            drop trigger if exists bank_matches_guard on bank_matches;
            drop trigger if exists bank_matches_consistent on bank_matches;
            drop trigger if exists bank_statement_lines_consistent on bank_statement_lines;
            drop function if exists journal_entries_matched_reversal_guard();
            drop function if exists reconciliations_finalised_check();
            drop function if exists reconciliations_guard();
            drop function if exists bank_statement_lines_guard();
            drop function if exists bank_matches_guard();
            drop function if exists bank_matches_check();
            drop function if exists bank_lines_check();
            drop function if exists bank_line_check_one(bigint);
        SQL);
    }
};
