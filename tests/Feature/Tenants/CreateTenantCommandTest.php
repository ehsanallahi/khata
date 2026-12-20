<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Hash;

it('creates a company with its chart, its current fiscal year and a new owner', function (): void {
    $this->artisan('tenant:create', ['name' => 'Acme Traders', '--currency' => 'pkr', '--fiscal-start' => '7', '--timezone' => 'Asia/Karachi', '--owner-email' => 'Owner@Acme.test', '--owner-name' => 'Ayesha'])
        ->expectsQuestion('Owner\'s password (at least 12 characters)', 'correct-horse-battery')
        ->expectsQuestion('Repeat the password', 'correct-horse-battery')
        ->expectsOutputToContain('Created Acme Traders (PKR)')
        ->assertSuccessful();

    $tenant = Tenant::query()->where('name', 'Acme Traders')->sole();
    $owner = User::query()->where('email', 'owner@acme.test')->sole();

    expect($tenant->base_currency)->toBe('PKR')
        ->and($tenant->fiscal_year_start_month)->toBe(7)
        ->and($tenant->timezone)->toBe('Asia/Karachi')
        ->and(Hash::check('correct-horse-battery', $owner->password))->toBeTrue()
        ->and($tenant->users()->whereKey($owner->id)->first()?->membership?->role)->toBe(TenantRole::Owner);

    app(TenantContext::class)->runAs($tenant, function (): void {
        // 2026-07-15 with a July start: the year running July 2026 to June 2027.
        expect(Account::query()->count())->toBe(38)
            ->and(FiscalYear::query()->sole()->starts_on->format('Y-m-d'))->toBe('2026-07-01');
    });
});

it('asks for everything not given', function (): void {
    $this->artisan('tenant:create')
        ->expectsQuestion('Company name', 'Bazaar Co')
        ->expectsQuestion('Base currency (ISO 4217)', 'USD')
        ->expectsQuestion('Month the fiscal year starts (1-12)', '1')
        ->expectsQuestion('Timezone', 'UTC')
        ->expectsQuestion('Owner\'s email', 'sam@bazaar.test')
        ->expectsQuestion('Owner\'s name', 'Sam')
        ->expectsQuestion('Owner\'s password (at least 12 characters)', 'a-long-enough-pass')
        ->expectsQuestion('Repeat the password', 'a-long-enough-pass')
        ->assertSuccessful();

    expect(Tenant::query()->where('name', 'Bazaar Co')->exists())->toBeTrue();
});

it('reuses an existing user as owner without touching their password', function (): void {
    $user = User::factory()->create(['email' => 'existing@khata.test', 'password' => 'old-password-kept']);

    $this->artisan('tenant:create', ['name' => 'Second Co', '--currency' => 'USD', '--fiscal-start' => '1', '--timezone' => 'UTC', '--owner-email' => 'existing@khata.test'])
        ->expectsOutputToContain('existing user existing@khata.test')
        ->assertSuccessful();

    $tenant = Tenant::query()->where('name', 'Second Co')->sole();
    expect($tenant->users()->whereKey($user->id)->exists())->toBeTrue()
        ->and(Hash::check('old-password-kept', $user->fresh()?->password ?? ''))->toBeTrue();
});

it('generates and prints a password when run without interaction', function (): void {
    $this->artisan('tenant:create', ['name' => 'Scripted Co', '--currency' => 'USD', '--fiscal-start' => '1', '--timezone' => 'UTC', '--owner-email' => 'ops@scripted.test', '--owner-name' => 'Ops', '--no-interaction' => true])
        ->expectsOutputToContain('Generated password, shown once:')
        ->assertSuccessful();

    expect(User::query()->where('email', 'ops@scripted.test')->exists())->toBeTrue();
});

it('refuses bad input and creates nothing', function (array $options, string $message): void {
    $this->artisan('tenant:create', ['name' => 'Bad Co', '--owner-email' => 'x@bad.test', '--owner-name' => 'X', '--no-interaction' => true, ...$options])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(Tenant::query()->where('name', 'Bad Co')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'x@bad.test')->exists())->toBeFalse();
})->with([
    'currency' => [['--currency' => 'DOLLARS', '--fiscal-start' => '1', '--timezone' => 'UTC'], 'currency'],
    'month' => [['--currency' => 'USD', '--fiscal-start' => '13', '--timezone' => 'UTC'], 'fiscal start'],
    'timezone' => [['--currency' => 'USD', '--fiscal-start' => '1', '--timezone' => 'Mars/Olympus'], 'timezone'],
]);

it('refuses mismatched passwords and creates nothing', function (): void {
    $this->artisan('tenant:create', ['name' => 'Typo Co', '--currency' => 'USD', '--fiscal-start' => '1', '--timezone' => 'UTC', '--owner-email' => 't@typo.test', '--owner-name' => 'T'])
        ->expectsQuestion('Owner\'s password (at least 12 characters)', 'first-password-1')
        ->expectsQuestion('Repeat the password', 'second-password-2')
        ->expectsOutputToContain('do not match')
        ->assertFailed();

    expect(Tenant::query()->where('name', 'Typo Co')->exists())->toBeFalse();
});

it('refuses a short password', function (): void {
    $this->artisan('tenant:create', ['name' => 'Short Co', '--currency' => 'USD', '--fiscal-start' => '1', '--timezone' => 'UTC', '--owner-email' => 's@short.test', '--owner-name' => 'S'])
        ->expectsQuestion('Owner\'s password (at least 12 characters)', 'short')
        ->expectsQuestion('Repeat the password', 'short')
        ->expectsOutputToContain('at least 12')
        ->assertFailed();

    expect(User::query()->where('email', 's@short.test')->exists())->toBeFalse();
});
