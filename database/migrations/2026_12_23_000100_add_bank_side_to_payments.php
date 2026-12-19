<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-5.3: a payment may land in a bank account whose currency differs from the
 * party's. The payment's own amount stays in the party's currency (what it
 * settles); these columns record what moved through the bank. They are null
 * when the two currencies are the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->char('bank_currency', 3)->nullable();
            $table->bigInteger('bank_amount_minor')->nullable();
            $table->decimal('bank_fx_rate', 18, 8)->nullable();
        });

        DB::statement(<<<'SQL'
            alter table payments
                add constraint payments_bank_side_complete check (
                    (bank_currency is null and bank_amount_minor is null and bank_fx_rate is null)
                    or (bank_currency is not null and bank_amount_minor is not null and bank_fx_rate is not null)
                ),
                add constraint payments_bank_side_cross_currency check (bank_currency is null or bank_currency <> currency),
                add constraint payments_bank_currency_iso check (bank_currency is null or bank_currency ~ '^[A-Z]{3}$'),
                add constraint payments_bank_amount_positive check (bank_amount_minor is null or bank_amount_minor > 0),
                add constraint payments_bank_rate_positive check (bank_fx_rate is null or bank_fx_rate > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['bank_currency', 'bank_amount_minor', 'bank_fx_rate']);
        });
    }
};
