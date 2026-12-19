<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Banking and reconciliation (SRS §4 "Banking and tax", FR-6).
|
| A statement line is matched to journal *lines* on the bank's ledger
| account, through bank_matches. Nothing here is a balance: what is cleared
| is derived from active matches, and the difference shown in the
| workspace is computed at read time.
|
| Differences from the SRS sketch, all agreed in the Phase 5 plan:
|  - bank_statement_lines.matched_journal_entry_id is replaced by
|    bank_matches (statement line, journal line). FR-6.4 asks for
|    many-to-one matches and splits, which one column cannot hold, and one
|    entry can touch a bank account more than once. Matches are append-only:
|    unmatching stamps unmatched_at.
|  - bank_statement_lines carries bank_account_id, so the SRS's unique
|    (tenant_id, bank_account_id, import_hash) can be a real constraint. A
|    three-column foreign key keeps it equal to its statement's.
|  - bank_accounts gains reconcile_from (ledger lines dated earlier count as
|    already cleared) and import_mapping (FR-6.1, remembered per account).
|  - reconciliations is new. The SRS names it in the API (§7) but not in the
|    data model.
*/

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table): void {
            // The statement balance on the day before reconcile_from: where
            // the first reconciliation opens.
            $table->bigInteger('opening_balance_minor')->default(0);
            $table->date('reconcile_from')->nullable();
            $table->jsonb('import_mapping')->nullable();
        });

        Schema::create('bank_statements', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->tenantForeignId('bank_account_id', 'bank_accounts');
            $table->timestampTz('imported_at')->useCurrent();
            $table->string('filename');
            $table->date('period_start');
            $table->date('period_end');
            // The running balance on the latest row, when the file has one.
            // A fact about the file, used to prefill a reconciliation.
            $table->bigInteger('closing_balance_minor')->nullable();
            $table->integer('line_count');
            $table->integer('skipped_count');
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();

            $table->unique(['tenant_id', 'id', 'bank_account_id']);
        });

        DB::statement(<<<'SQL'
            alter table bank_statements
                add constraint bank_statements_period check (period_end >= period_start),
                add constraint bank_statements_counts check (line_count >= 0 and skipped_count >= 0)
            SQL);

        Schema::create('reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->tenantForeignId('bank_account_id', 'bank_accounts');
            // The statement's end date and its balances, as the bank states
            // them. opening is the previous reconciliation's closing (or the
            // bank account's opening balance), fixed when this one starts.
            $table->date('statement_date');
            $table->bigInteger('opening_balance_minor');
            $table->bigInteger('closing_balance_minor');
            $table->string('status', 10)->default('open');
            $table->timestampTz('finalised_at')->nullable();
            $table->foreignId('finalised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id', 'bank_account_id']);
        });

        DB::statement(<<<'SQL'
            alter table reconciliations
                add constraint reconciliations_status_valid check (status in ('open', 'finalised')),
                add constraint reconciliations_finalised_complete check ((status = 'finalised') = (finalised_at is not null))
            SQL);

        // One reconciliation in progress per bank account.
        DB::statement("create unique index reconciliations_one_open on reconciliations (tenant_id, bank_account_id) where status = 'open'");

        Schema::create('bank_statement_lines', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->unsignedBigInteger('bank_statement_id');
            $table->tenantForeignId('bank_account_id', 'bank_accounts');
            $table->date('transaction_date');
            $table->text('description');
            $table->string('reference')->nullable();
            // Signed, in the bank account's currency: positive is money in.
            $table->bigInteger('amount_minor');
            $table->bigInteger('running_balance_minor')->nullable();
            $table->char('import_hash', 64);
            $table->string('status', 10)->default('unmatched');
            // Set when a reconciliation is finalised, cleared if it is unlocked.
            $table->unsignedBigInteger('reconciliation_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['tenant_id', 'bank_account_id', 'import_hash']);
            $table->index(['tenant_id', 'bank_statement_id']);
            $table->index(['tenant_id', 'bank_account_id', 'transaction_date']);
            $table->index(['tenant_id', 'reconciliation_id']);

            $table->foreign(['tenant_id', 'bank_statement_id', 'bank_account_id'])
                ->references(['tenant_id', 'id', 'bank_account_id'])->on('bank_statements')->restrictOnDelete();
            $table->foreign(['tenant_id', 'reconciliation_id', 'bank_account_id'])
                ->references(['tenant_id', 'id', 'bank_account_id'])->on('reconciliations')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            alter table bank_statement_lines
                add constraint bank_statement_lines_status_valid check (status in ('unmatched', 'matched', 'excluded')),
                add constraint bank_statement_lines_amount_non_zero check (amount_minor <> 0),
                add constraint bank_statement_lines_hash_hex check (import_hash ~ '^[0-9a-f]{64}$'),
                add constraint bank_statement_lines_stamped_settled check (reconciliation_id is null or status <> 'unmatched')
            SQL);

        Schema::create('bank_matches', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->tenantForeignId('bank_statement_line_id', 'bank_statement_lines');
            $table->tenantForeignId('journal_line_id', 'journal_lines');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('unmatched_at')->nullable();
            $table->foreignId('unmatched_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // A ledger line clears against one statement line at a time.
        DB::statement('create unique index bank_matches_line_once on bank_matches (journal_line_id) where unmatched_at is null');
        DB::statement('create index bank_matches_active on bank_matches (bank_statement_line_id) where unmatched_at is null');

        Schema::create('bank_rules', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            // Null: applies to every bank account.
            $table->tenantForeignId('bank_account_id', 'bank_accounts', nullable: true);
            $table->string('name');
            $table->integer('priority')->default(100);
            $table->string('match_field', 20);
            $table->string('match_operator', 20);
            $table->string('match_value');
            $table->tenantForeignId('target_account_id', 'accounts');
            $table->string('set_description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            alter table bank_rules
                add constraint bank_rules_field_valid check (match_field in ('description', 'reference')),
                add constraint bank_rules_operator_valid check (match_operator in ('contains', 'starts_with', 'ends_with', 'equals')),
                add constraint bank_rules_value_present check (length(btrim(match_value)) > 0)
            SQL);
    }

    public function down(): void
    {
        foreach (['bank_rules', 'bank_matches', 'bank_statement_lines', 'reconciliations', 'bank_statements'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('bank_accounts', function (Blueprint $table): void {
            $table->dropColumn(['opening_balance_minor', 'reconcile_from', 'import_mapping']);
        });
    }
};
