<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-8.2: a closed fiscal year records the entry that moved its income and
 * expense into retained earnings (null when there was nothing to move), who
 * closed it and when. Closing is one-way, and a closed year's periods cannot
 * reopen: the trigger refuses it even against raw SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_years', function (Blueprint $table): void {
            $table->tenantForeignId('closing_entry_id', 'journal_entries', nullable: true);
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::unprepared(<<<'SQL'
            alter table fiscal_years
                add constraint fiscal_years_closed_complete check ((status = 'closed') = (closed_at is not null));

            create or replace function fiscal_years_guard() returns trigger
            language plpgsql as $$
            begin
                if old.status = 'closed' and (new.status <> 'closed'
                    or new.closing_entry_id is distinct from old.closing_entry_id
                    or new.starts_on <> old.starts_on or new.ends_on <> old.ends_on) then
                    raise exception 'fiscal_year_closed: fiscal year % is closed', old.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$;

            create trigger fiscal_years_guard before update on fiscal_years
                for each row execute function fiscal_years_guard();

            create or replace function periods_closed_year_guard() returns trigger
            language plpgsql as $$
            begin
                if new.status = 'open' and old.status <> 'open'
                    and exists (select 1 from fiscal_years where id = new.fiscal_year_id and status = 'closed') then
                    raise exception 'fiscal_year_closed: period % belongs to a closed fiscal year', old.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$;

            create trigger periods_closed_year_guard before update on periods
                for each row execute function periods_closed_year_guard();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop trigger if exists periods_closed_year_guard on periods;
            drop function if exists periods_closed_year_guard();
            drop trigger if exists fiscal_years_guard on fiscal_years;
            drop function if exists fiscal_years_guard();
            alter table fiscal_years drop constraint if exists fiscal_years_closed_complete;
            SQL);

        Schema::table('fiscal_years', function (Blueprint $table): void {
            $table->dropColumn(['closing_entry_id', 'closed_at', 'closed_by']);
        });
    }
};
