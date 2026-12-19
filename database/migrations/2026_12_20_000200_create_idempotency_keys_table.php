<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| §7 conventions: write endpoints accept an Idempotency-Key header and return
| the original response on a repeat. A key belongs to one user in one tenant.
| A row with no response_status is a request still in flight.
*/

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 255);
            $table->char('request_hash', 64);
            $table->smallInteger('response_status')->nullable();
            $table->text('response_body')->nullable();
            $table->string('response_content_type', 100)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['tenant_id', 'user_id', 'key']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
