<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| FR-8.5 and §6 Auditability: every create, update, post, reverse, close and
| lock writes a row with before and after state. Append-only — a trigger
| refuses UPDATE and DELETE, so not even raw SQL can rewrite history.
*/

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 30);
            // The resource's API type ("journal-entries", "accounts"), never a
            // PHP class name: stable across refactors and safe to expose.
            $table->string('auditable_type', 50);
            $table->unsignedBigInteger('auditable_id');
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'auditable_type', 'auditable_id']);
            $table->index(['tenant_id', 'created_at']);
        });

        DB::statement(<<<'SQL'
            create or replace function audit_logs_append_only() returns trigger
            language plpgsql as $$
            begin
                raise exception 'audit_log_append_only: audit log rows cannot be changed or removed'
                    using errcode = 'P0001';
            end;
            $$
            SQL);

        DB::statement(<<<'SQL'
            create trigger audit_logs_append_only
                before update or delete on audit_logs
                for each row execute function audit_logs_append_only()
            SQL);

        // A row-level trigger does not see TRUNCATE.
        DB::statement(<<<'SQL'
            create trigger audit_logs_no_truncate
                before truncate on audit_logs
                for each statement execute function audit_logs_append_only()
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        DB::statement('drop function if exists audit_logs_append_only()');
    }
};
