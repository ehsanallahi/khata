<?php

declare(strict_types=1);

namespace Tests\Support\Ledger;

use App\Actions\Journal\PostJournalEntry;
use App\Actions\Tenants\CreateTenant;
use App\Enums\TenantRole;
use App\Models\Account;
use App\Models\JournalEntry as JournalEntryModel;
use App\Models\Period;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use DateTimeImmutable;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * Ledger-ready tenants for feature tests. Tests freeze the clock at
 * 2026-07-15 (see TestCase), so a tenant with a January fiscal year start
 * has its 2026 fiscal year open: twelve periods, January to December.
 */
final class LedgerFixtures
{
    public static function tenant(string $baseCurrency = 'USD', int $fiscalStartMonth = 1, ?User $owner = null): Tenant
    {
        return app(CreateTenant::class)->execute('Ledger Co', $baseCurrency, $fiscalStartMonth, 'UTC', $owner);
    }

    public static function member(Tenant $tenant, TenantRole $role = TenantRole::Owner): User
    {
        return User::factory()->memberOf($tenant, $role)->create();
    }

    /**
     * Make $tenant the current tenant for the rest of the test.
     */
    public static function actAs(Tenant $tenant): void
    {
        app(TenantContext::class)->set($tenant, TenantRole::Owner);
    }

    /**
     * Id of the current tenant's account with this code.
     */
    public static function account(string $code): int
    {
        return Account::query()->where('code', $code)->valueOrFail('id');
    }

    public static function period(string $date): Period
    {
        return Period::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->firstOrFail();
    }

    /**
     * Post a two-line base-currency entry in the current tenant.
     */
    public static function post(int $amount = 10_000, string $date = '2026-07-15', string $debit = '1120', string $credit = '4100'): JournalEntryModel
    {
        $base = new Currency(app(TenantContext::class)->tenant()->base_currency);

        $entry = (new JournalEntryBuilder($base, new DateTimeImmutable($date), 'Fixture entry'))
            ->debit(self::account($debit), Money::of($amount, $base))
            ->credit(self::account($credit), Money::of($amount, $base))
            ->build();

        return app(PostJournalEntry::class)->execute($entry);
    }

    /**
     * Post an entry into $tenant without disturbing the current context.
     */
    public static function postIn(Tenant $tenant, int $amount = 10_000, string $date = '2026-07-15'): JournalEntryModel
    {
        return app(TenantContext::class)->runAs($tenant, fn (): JournalEntryModel => self::post($amount, $date));
    }

    /**
     * Valid API payload for a manual entry.
     *
     * @return array<string, mixed>
     */
    public static function payload(int $amount = 10_000, string $date = '2026-07-15', string $debit = '1120', string $credit = '4100'): array
    {
        return [
            'entry_date' => $date,
            'description' => 'Office rent July',
            'reference' => 'RENT-07',
            'lines' => [
                ['account_id' => self::account($debit), 'debit' => $amount, 'memo' => 'debit side'],
                ['account_id' => self::account($credit), 'credit' => $amount],
            ],
        ];
    }
}
