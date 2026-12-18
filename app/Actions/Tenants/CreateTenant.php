<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Actions\Accounts\SeedDefaultChart;
use App\Actions\Periods\OpenFiscalYear;
use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RaviStack\Ledger\Period\FiscalCalendar;

/**
 * A new tenant, ready to post: owner membership, default chart of accounts,
 * and the fiscal year containing today open.
 */
final readonly class CreateTenant
{
    public function __construct(
        private TenantContext $context,
        private SeedDefaultChart $seedChart,
        private OpenFiscalYear $openFiscalYear,
    ) {}

    public function execute(
        string $name,
        string $baseCurrency,
        int $fiscalYearStartMonth = 1,
        string $timezone = 'UTC',
        ?User $owner = null,
        ?string $slug = null,
    ): Tenant {
        return DB::transaction(function () use ($name, $baseCurrency, $fiscalYearStartMonth, $timezone, $owner, $slug): Tenant {
            $tenant = Tenant::query()->create([
                'name' => $name,
                'slug' => $slug ?? Str::slug($name).'-'.Str::lower(Str::random(6)),
                'base_currency' => $baseCurrency,
                'fiscal_year_start_month' => $fiscalYearStartMonth,
                'timezone' => $timezone,
            ]);

            if ($owner !== null) {
                $tenant->users()->attach($owner->id, ['role' => TenantRole::Owner->value]);
            }

            $this->context->runAs($tenant, function () use ($fiscalYearStartMonth, $timezone): void {
                $this->seedChart->execute();

                $today = CarbonImmutable::now($timezone)->startOfDay();
                $year = (new FiscalCalendar($fiscalYearStartMonth))->yearContaining($today);
                $this->openFiscalYear->execute((int) $year->startsOn->format('Y'));
            });

            return $tenant;
        });
    }
}
