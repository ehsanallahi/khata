<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A new company and its owner, in one transaction: the owner is an existing
 * user found by email, or a new one with the given name and password. Used
 * by `tenant:create`, which is how a live install gets its first company.
 */
final readonly class SetUpTenant
{
    public function __construct(private CreateTenant $createTenant) {}

    /**
     * @return array{tenant: Tenant, owner: User, owner_created: bool}
     */
    public function execute(
        string $name,
        string $baseCurrency,
        int $fiscalYearStartMonth,
        string $timezone,
        string $ownerEmail,
        ?string $ownerName = null,
        ?string $ownerPassword = null,
    ): array {
        return DB::transaction(function () use ($name, $baseCurrency, $fiscalYearStartMonth, $timezone, $ownerEmail, $ownerName, $ownerPassword): array {
            $owner = User::query()->where('email', $ownerEmail)->first();
            $created = $owner === null;

            if ($owner === null) {
                if ($ownerName === null || $ownerPassword === null) {
                    throw new \InvalidArgumentException('A new owner needs a name and a password.');
                }

                $owner = User::query()->create([
                    'name' => $ownerName,
                    'email' => $ownerEmail,
                    'password' => $ownerPassword,
                ]);
            }

            $tenant = $this->createTenant->execute($name, $baseCurrency, $fiscalYearStartMonth, $timezone, $owner);

            return ['tenant' => $tenant, 'owner' => $owner, 'owner_created' => $created];
        });
    }
}
