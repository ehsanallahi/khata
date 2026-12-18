<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Phase 1: one demo tenant and owner so the app can be signed into.
 * The twelve-month demo dataset (SRS §6 "Demo data") arrives in phase 7.
 *
 * Do not add WithoutModelEvents here or in any seeder: model events are how
 * tenant_id is stamped on tenant-owned rows.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(['slug' => 'demo-trading'], [
            'name' => 'Demo Trading Co',
            'base_currency' => 'USD',
            'fiscal_year_start_month' => 7,
            'timezone' => 'Asia/Karachi',
        ]);

        $owner = User::query()->firstOrCreate(['email' => 'owner@khata.test'], [
            'name' => 'Demo Owner',
            'password' => 'password',
        ]);

        $tenant->users()->syncWithoutDetaching([$owner->id => ['role' => TenantRole::Owner->value]]);
    }
}
