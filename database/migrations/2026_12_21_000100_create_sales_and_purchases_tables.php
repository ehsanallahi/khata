<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Sales, purchases and payments (SRS §4 "Sales and purchases", FR-3 to FR-5).
|
| Documents (invoices, credit notes, bills, expenses) share one shape: a header
| with totals in the document currency and a fixed exchange rate, and lines
| that each carry their share of the discount and tax. Totals are facts about
| the document, frozen when it posts; what is still owed is never stored. It
| is total minus active allocations, read at query time.
|
| Differences from the SRS sketch, all deliberate:
|  - invoices.amount_paid_minor is not stored (CLAUDE.md "the one rule").
|    status holds the lifecycle (draft|issued|void); paid and partial are
|    derived from allocations (FR-3.6).
|  - payment_allocations is `allocations`, shared by payments and credit
|    notes, with one nullable foreign key per side instead of a polymorphic
|    pair, so every reference is a real composite foreign key.
|  - lines name their ledger account `account_id` on every document type.
|  - payments name their party with customer_id / vendor_id for the same
|    reason as allocations.
*/

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->string('name');
            $table->tenantForeignId('account_id', 'accounts');
            $table->char('currency', 3);
            $table->date('last_reconciled_on')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'account_id']);
        });

        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            // One unit of `base` is worth `rate` units of `quote`.
            $table->char('base', 3);
            $table->char('quote', 3);
            $table->decimal('rate', 18, 8);
            $table->date('rate_date');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['tenant_id', 'base', 'quote', 'rate_date']);
        });

        Schema::create('tax_rates', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->string('name', 100);
            // A percentage: 17.5000 means 17.5 %.
            $table->decimal('rate', 7, 4);
            $table->tenantForeignId('collected_account_id', 'accounts', nullable: true);
            $table->tenantForeignId('paid_account_id', 'accounts', nullable: true);
            $table->date('effective_from')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestampsTz();
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->string('name');
            $table->string('email')->nullable();
            $table->jsonb('billing_address')->nullable();
            $table->char('currency', 3);
            $table->smallInteger('payment_terms_days')->default(30);
            $table->tenantForeignId('receivable_account_id', 'accounts', nullable: true);
            $table->boolean('is_archived')->default(false);
            $table->timestampsTz();

            $table->index(['tenant_id', 'name']);
        });

        Schema::create('vendors', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->string('name');
            $table->string('email')->nullable();
            $table->char('currency', 3);
            $table->smallInteger('payment_terms_days')->default(30);
            $table->tenantForeignId('payable_account_id', 'accounts', nullable: true);
            $table->boolean('is_archived')->default(false);
            $table->timestampsTz();

            $table->index(['tenant_id', 'name']);
        });

        $this->document('invoices', 'customer_id', 'customers', function (Blueprint $table): void {
            $table->date('issue_date');
            $table->date('due_date');
            $table->string('reference')->nullable();
            $table->timestampTz('issued_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
        });

        $this->document('credit_notes', 'customer_id', 'customers', function (Blueprint $table): void {
            $table->tenantForeignId('invoice_id', 'invoices', nullable: true);
            $table->date('issue_date');
            $table->string('reference')->nullable();
            $table->timestampTz('issued_at')->nullable();
        });

        $this->document('bills', 'vendor_id', 'vendors', function (Blueprint $table): void {
            $table->date('bill_date');
            $table->date('due_date');
            // The supplier's own invoice number.
            $table->string('vendor_reference')->nullable();
            $table->timestampTz('approved_at')->nullable();
        });

        $this->document('expenses', 'vendor_id', 'vendors', function (Blueprint $table): void {
            $table->tenantForeignId('bank_account_id', 'bank_accounts');
            $table->date('expense_date');
            $table->string('reference')->nullable();
            $table->timestampTz('posted_at')->nullable();
        }, partyNullable: true);

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->string('number', 30)->nullable();
            $table->string('direction', 10);
            $table->tenantForeignId('customer_id', 'customers', nullable: true);
            $table->tenantForeignId('vendor_id', 'vendors', nullable: true);
            $table->date('payment_date');
            $table->tenantForeignId('bank_account_id', 'bank_accounts');
            // The receivable or payable account the payment clears.
            $table->tenantForeignId('control_account_id', 'accounts');
            $table->char('currency', 3);
            $table->decimal('fx_rate', 18, 8)->default(1);
            $table->bigInteger('amount_minor');
            $table->bigInteger('base_amount_minor')->nullable();
            $table->string('method', 20);
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('draft');
            $table->tenantForeignId('journal_entry_id', 'journal_entries', nullable: true);
            $table->tenantForeignId('reversal_entry_id', 'journal_entries', nullable: true);
            $table->timestampTz('posted_at')->nullable();
            $table->timestampTz('reversed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'payment_date']);
        });

        DB::statement(<<<'SQL'
            alter table payments
                add constraint payments_direction_valid check (direction in ('received', 'made')),
                add constraint payments_party_matches_direction check (
                    (direction = 'received' and customer_id is not null and vendor_id is null)
                    or (direction = 'made' and vendor_id is not null and customer_id is null)
                ),
                add constraint payments_method_valid check (method in ('bank_transfer', 'cash', 'card', 'cheque', 'other')),
                add constraint payments_status_valid check (status in ('draft', 'posted', 'reversed')),
                add constraint payments_amount_positive check (amount_minor > 0),
                add constraint payments_currency_iso check (currency ~ '^[A-Z]{3}$'),
                add constraint payments_rate_positive check (fx_rate > 0),
                add constraint payments_posted_complete check (
                    status = 'draft'
                    or (number is not null and journal_entry_id is not null and base_amount_minor is not null and posted_at is not null)
                ),
                add constraint payments_reversed_complete check (
                    (status = 'reversed') = (reversal_entry_id is not null and reversed_at is not null)
                )
            SQL);

        Schema::create('allocations', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            // Exactly one source (what pays) and one target (what is paid).
            $table->tenantForeignId('payment_id', 'payments', nullable: true);
            $table->tenantForeignId('credit_note_id', 'credit_notes', nullable: true);
            $table->tenantForeignId('invoice_id', 'invoices', nullable: true);
            $table->tenantForeignId('bill_id', 'bills', nullable: true);
            $table->date('allocation_date');
            // In the shared document currency.
            $table->bigInteger('amount_minor');
            // The base value of the allocated amount on each side. They differ
            // when the two documents carry different exchange rates; the
            // difference is posted as realised FX gain or loss (FR-5.3).
            $table->bigInteger('target_base_minor');
            $table->bigInteger('source_base_minor');
            $table->tenantForeignId('fx_entry_id', 'journal_entries', nullable: true);
            $table->timestampTz('reversed_at')->nullable();
            $table->tenantForeignId('fx_reversal_entry_id', 'journal_entries', nullable: true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement(<<<'SQL'
            alter table allocations
                add constraint allocations_one_source check (num_nonnulls(payment_id, credit_note_id) = 1),
                add constraint allocations_one_target check (num_nonnulls(invoice_id, bill_id) = 1),
                add constraint allocations_credit_note_targets_invoice check (credit_note_id is null or invoice_id is not null),
                add constraint allocations_amount_positive check (amount_minor > 0),
                add constraint allocations_base_non_negative check (target_base_minor >= 0 and source_base_minor >= 0),
                add constraint allocations_fx_entry_iff_difference check (
                    (fx_entry_id is null) = (target_base_minor = source_base_minor)
                ),
                add constraint allocations_fx_reversal_needs_reversal check (fx_reversal_entry_id is null or reversed_at is not null),
                add constraint allocations_fx_reversed_with_allocation check (
                    reversed_at is null or fx_entry_id is null or fx_reversal_entry_id is not null
                )
            SQL);

        DB::statement('create index allocations_invoice on allocations (tenant_id, invoice_id) where invoice_id is not null');
        DB::statement('create index allocations_bill on allocations (tenant_id, bill_id) where bill_id is not null');
        DB::statement('create index allocations_payment on allocations (tenant_id, payment_id) where payment_id is not null');
        DB::statement('create index allocations_credit_note on allocations (tenant_id, credit_note_id) where credit_note_id is not null');

        Schema::create('attachments', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->string('attachable_type', 30);
            $table->unsignedBigInteger('attachable_id');
            $table->string('disk', 30);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->bigInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'attachable_type', 'attachable_id']);
        });

        DB::statement(<<<'SQL'
            alter table attachments
                add constraint attachments_type_valid check (attachable_type in ('bills', 'expenses')),
                add constraint attachments_size_positive check (size_bytes > 0)
            SQL);
    }

    public function down(): void
    {
        foreach (['attachments', 'allocations', 'payments', 'expense_lines', 'expenses', 'bill_lines', 'bills',
            'credit_note_lines', 'credit_notes', 'invoice_lines', 'invoices', 'vendors', 'customers',
            'tax_rates', 'exchange_rates', 'bank_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * A document header and its lines. $extra adds the type's own columns.
     *
     * @param  Closure(Blueprint): void  $extra
     */
    private function document(string $table, string $partyColumn, string $partyTable, Closure $extra, bool $partyNullable = false): void
    {
        Schema::create($table, function (Blueprint $t) use ($partyColumn, $partyTable, $extra, $partyNullable): void {
            $t->id();
            $t->tenantScoped();
            $t->tenantForeignId($partyColumn, $partyTable, nullable: $partyNullable);
            // Assigned when the document posts, from a gapless sequence.
            $t->string('number', 30)->nullable();
            $extra($t);
            $t->char('currency', 3);
            $t->decimal('fx_rate', 18, 8)->default(1);
            $t->bigInteger('subtotal_minor')->default(0);
            $t->bigInteger('discount_minor')->default(0);
            $t->bigInteger('tax_minor')->default(0);
            $t->bigInteger('total_minor')->default(0);
            // The total in base currency, as posted to the control account.
            $t->bigInteger('base_total_minor')->nullable();
            // Receivable, payable or (for expenses) bank account credited/debited for the total.
            $t->tenantForeignId('control_account_id', 'accounts', nullable: true);
            $t->text('notes')->nullable();
            $t->string('status', 10)->default('draft');
            $t->tenantForeignId('journal_entry_id', 'journal_entries', nullable: true);
            $t->tenantForeignId('void_entry_id', 'journal_entries', nullable: true);
            $t->timestampTz('voided_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();

            $t->unique(['tenant_id', 'number']);
        });

        $posted = match ($table) {
            'invoices', 'credit_notes' => 'issued',
            'bills' => 'approved',
            'expenses' => 'posted',
            default => throw new LogicException("Unknown document table {$table}."),
        };

        DB::statement(<<<SQL
            alter table {$table}
                add constraint {$table}_status_valid check (status in ('draft', '{$posted}', 'void')),
                add constraint {$table}_amounts_non_negative check (
                    subtotal_minor >= 0 and discount_minor >= 0 and tax_minor >= 0 and total_minor >= 0
                ),
                add constraint {$table}_discount_within_subtotal check (discount_minor <= subtotal_minor),
                add constraint {$table}_total_arithmetic check (total_minor = subtotal_minor - discount_minor + tax_minor),
                add constraint {$table}_currency_iso check (currency ~ '^[A-Z]{3}$'),
                add constraint {$table}_rate_positive check (fx_rate > 0),
                add constraint {$table}_posted_complete check (
                    status = 'draft' or (
                        number is not null and journal_entry_id is not null and base_total_minor is not null
                        and control_account_id is not null and total_minor > 0
                    )
                ),
                add constraint {$table}_void_complete check ((status = 'void') = (void_entry_id is not null and voided_at is not null))
            SQL);

        $lines = match ($table) {
            'invoices' => 'invoice_lines',
            'credit_notes' => 'credit_note_lines',
            'bills' => 'bill_lines',
            'expenses' => 'expense_lines',
        };
        $parent = match ($table) {
            'invoices' => 'invoice_id',
            'credit_notes' => 'credit_note_id',
            'bills' => 'bill_id',
            'expenses' => 'expense_id',
        };

        Schema::create($lines, function (Blueprint $t) use ($table, $parent): void {
            $t->id();
            $t->tenantScoped();
            $t->tenantForeignId($parent, $table);
            $t->integer('line_number');
            $t->text('description');
            $t->decimal('quantity', 14, 4);
            $t->bigInteger('unit_price_minor');
            $t->tenantForeignId('tax_rate_id', 'tax_rates', nullable: true);
            // The rate applied, copied so a later edit to the tax rate cannot
            // change what an issued document says.
            $t->decimal('tax_rate', 7, 4)->nullable();
            $t->bigInteger('line_total_minor');
            $t->bigInteger('discount_minor')->default(0);
            $t->bigInteger('tax_minor')->default(0);
            $t->tenantForeignId('account_id', 'accounts');

            $t->unique([$parent, 'line_number']);
        });

        DB::statement(<<<SQL
            alter table {$lines}
                add constraint {$lines}_quantity_positive check (quantity > 0),
                add constraint {$lines}_amounts_non_negative check (
                    unit_price_minor >= 0 and line_total_minor >= 0 and discount_minor >= 0 and tax_minor >= 0
                ),
                add constraint {$lines}_discount_within_total check (discount_minor <= line_total_minor),
                add constraint {$lines}_tax_rate_with_id check ((tax_rate_id is null) = (tax_rate is null))
            SQL);
    }
};
