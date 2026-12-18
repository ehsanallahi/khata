<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the probe tables with the same macros real migrations use.
 *
 * Postgres DDL is transactional, so under RefreshDatabase these tables are
 * rolled back with the rest of the test.
 */
final class ProbeSchema
{
    public static function create(): void
    {
        Schema::create('probes', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->string('label');
            $table->timestampsTz();
        });

        Schema::create('probe_children', function (Blueprint $table): void {
            $table->id();
            $table->tenantScoped();
            $table->tenantForeignId('probe_id', 'probes');
            $table->tenantForeignId('optional_probe_id', 'probes', nullable: true);
        });
    }
}
