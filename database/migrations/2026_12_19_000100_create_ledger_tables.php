<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| The core ledger schema (SRS §4 "Core ledger").
|
| Every table is tenant-scoped with composite foreign keys, so a row can only
| reference rows of its own tenant. Money is bigint minor units next to a
| char(3) currency. The invariants that need more than a column check live in
| the next migration as triggers.
*/

return new class extends Migration
{
    public function up(): void
    {
        // Needed for the exclusion constraint that stops periods overlapping.
        DB::statement('create extension if not exists btree_gist');

        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 50);
            $table->bigInteger('last_value');
            $table->primary(['tenant_id', 'name']);
        });

        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->tenantForeignId('parent_id', 'accounts', nullable: true);
            $table->string('code', 20);
            $table->string('name');
            $table->string('type', 10);
            $table->string('subtype', 50)->nullable();
            $table->char('currency', 3)->nullable();
            $table->boolean('is_postable')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'type']);
        });

        DB::statement(<<<'SQL'
            alter table accounts
                add constraint accounts_type_valid check (type in ('asset', 'liability', 'equity', 'income', 'expense')),
                add constraint accounts_currency_iso check (currency is null or currency ~ '^[A-Z]{3}$'),
                add constraint accounts_not_own_parent check (parent_id is null or parent_id <> id)
            SQL);

        // System accounts the modules look up by role (accounts receivable,
        // retained earnings, FX gain/loss, ...). At most one per tenant.
        DB::statement(<<<'SQL'
            create unique index accounts_one_system_subtype on accounts (tenant_id, subtype)
            where subtype in ('accounts_receivable', 'accounts_payable', 'tax_payable',
                              'tax_recoverable', 'retained_earnings', 'fx_gain_loss')
            SQL);

        Schema::create('fiscal_years', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 10)->default('open');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'starts_on']);
        });

        DB::statement(<<<'SQL'
            alter table fiscal_years
                add constraint fiscal_years_status_valid check (status in ('open', 'closed')),
                add constraint fiscal_years_range check (ends_on > starts_on),
                add constraint fiscal_years_no_overlap exclude using gist (
                    tenant_id with =, daterange(starts_on, ends_on, '[]') with &&
                )
            SQL);

        Schema::create('periods', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->tenantForeignId('fiscal_year_id', 'fiscal_years');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 10)->default('open');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'starts_on']);
        });

        DB::statement(<<<'SQL'
            alter table periods
                add constraint periods_status_valid check (status in ('open', 'closed', 'locked')),
                add constraint periods_range check (ends_on >= starts_on),
                add constraint periods_no_overlap exclude using gist (
                    tenant_id with =, daterange(starts_on, ends_on, '[]') with &&
                )
            SQL);

        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->tenantForeignId('period_id', 'periods', nullable: true);
            $table->bigInteger('entry_number')->nullable();
            $table->date('entry_date');
            $table->text('description');
            $table->string('reference')->nullable();
            $table->string('source_type', 50);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->tenantForeignId('reversed_entry_id', 'journal_entries', nullable: true);
            $table->string('status', 10)->default('draft');
            $table->timestampTz('posted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'entry_number']);
            $table->index(['tenant_id', 'entry_date']);
            $table->index(['tenant_id', 'source_type', 'source_id']);
        });

        DB::statement(<<<'SQL'
            alter table journal_entries
                add constraint journal_entries_status_valid check (status in ('draft', 'posted')),
                -- A posted entry has a number, a period and a posting time; a draft has none.
                add constraint journal_entries_posted_complete check (
                    (status = 'posted') = (entry_number is not null and period_id is not null and posted_at is not null)
                ),
                add constraint journal_entries_not_self_reversal check (reversed_entry_id is null or reversed_entry_id <> id)
            SQL);

        // An entry can be reversed once (by posted entries; drafts don't count).
        DB::statement(<<<'SQL'
            create unique index journal_entries_reversed_once on journal_entries (reversed_entry_id)
            where reversed_entry_id is not null and status = 'posted'
            SQL);

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->tenantForeignId('journal_entry_id', 'journal_entries');
            $table->tenantForeignId('account_id', 'accounts');
            $table->integer('line_number');
            $table->bigInteger('debit_minor')->default(0);
            $table->bigInteger('credit_minor')->default(0);
            $table->char('currency', 3);
            $table->bigInteger('base_debit_minor')->default(0);
            $table->bigInteger('base_credit_minor')->default(0);
            $table->decimal('fx_rate', 18, 8)->default(1);
            $table->text('memo')->nullable();
            $table->unsignedBigInteger('dimension_id')->nullable();

            $table->unique(['journal_entry_id', 'line_number']);
            $table->index(['tenant_id', 'account_id', 'journal_entry_id']);
        });

        DB::statement(<<<'SQL'
            alter table journal_lines
                add constraint journal_lines_one_side check ((debit_minor = 0) <> (credit_minor = 0)),
                add constraint journal_lines_non_negative check (
                    debit_minor >= 0 and credit_minor >= 0 and base_debit_minor >= 0 and base_credit_minor >= 0
                ),
                -- The base amount sits on the same side as the transaction amount.
                add constraint journal_lines_base_same_side check (
                    (base_debit_minor = 0 or debit_minor > 0) and (base_credit_minor = 0 or credit_minor > 0)
                ),
                add constraint journal_lines_currency_iso check (currency ~ '^[A-Z]{3}$'),
                add constraint journal_lines_rate_positive check (fx_rate > 0)
            SQL);

        // A cache of per-period movements, rebuildable from the journal. Signed
        // debit-positive: closing = opening + debit − credit.
        Schema::create('account_period_balances', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('period_id');
            $table->bigInteger('opening_minor')->default(0);
            $table->bigInteger('debit_minor')->default(0);
            $table->bigInteger('credit_minor')->default(0);
            $table->bigInteger('closing_minor')->default(0);

            $table->primary(['tenant_id', 'account_id', 'period_id']);
            $table->foreign(['tenant_id', 'account_id'])->references(['tenant_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'period_id'])->references(['tenant_id', 'id'])->on('periods')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            alter table account_period_balances
                add constraint account_period_balances_arithmetic check (closing_minor = opening_minor + debit_minor - credit_minor)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('account_period_balances');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('periods');
        Schema::dropIfExists('fiscal_years');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('document_sequences');
    }
};
