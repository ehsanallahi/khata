<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->char('base_currency', 3);
            $table->smallInteger('fiscal_year_start_month')->default(1);
            $table->string('timezone')->default('UTC');
            $table->jsonb('settings')->default('{}');
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            alter table tenants
                add constraint tenants_base_currency_iso check (base_currency ~ '^[A-Z]{3}$'),
                add constraint tenants_fiscal_month_range check (fiscal_year_start_month between 1 and 12)
            SQL);

        Schema::create('tenant_user', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->timestampsTz();

            $table->primary(['tenant_id', 'user_id']);
            $table->index('user_id');
        });

        DB::statement(<<<'SQL'
            alter table tenant_user
                add constraint tenant_user_role_valid check (role in ('owner', 'accountant', 'viewer'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_user');
        Schema::dropIfExists('tenants');
    }
};
