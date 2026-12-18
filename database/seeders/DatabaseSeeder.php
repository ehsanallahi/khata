<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Tenants\CreateTenant;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * One demo tenant, ready to post: owner, default chart of accounts, and the
 * current fiscal year open. The twelve-month demo dataset (SRS §6 "Demo
 * data") arrives in phase 7.
 *
 * Do not add WithoutModelEvents here or in any seeder: model events are how
 * tenant_id is stamped on tenant-owned rows.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(CreateTenant $createTenant): void
    {
        $owner = User::query()->firstOrCreate(['email' => 'owner@khata.test'], [
            'name' => 'Demo Owner',
            'password' => 'password',
        ]);

        if (Tenant::query()->where('slug', 'demo-trading')->exists()) {
            return;
        }

        $createTenant->execute(
            name: 'Demo Trading Co',
            baseCurrency: 'USD',
            fiscalYearStartMonth: 7,
            timezone: 'Asia/Karachi',
            owner: $owner,
            slug: 'demo-trading',
        );
    }
}
