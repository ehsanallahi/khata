<?php

declare(strict_types=1);

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoDataset;
use Illuminate\Database\Seeder;

/**
 * The demo tenant with twelve months of history (SRS §6 "Demo data"); see
 * DemoDataset. Sign in as owner@khata.test, accountant@khata.test or
 * viewer@khata.test, password "password". Seeding twice changes nothing.
 *
 * Do not add WithoutModelEvents here or in any seeder: model events are how
 * tenant_id is stamped on tenant-owned rows.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DemoDataset::seed(CarbonImmutable::today());
    }
}
