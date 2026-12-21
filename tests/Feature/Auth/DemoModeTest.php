<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/*
| Public demo mode (KHATA_DEMO): the SPA page carries a marker so the sign-in
| screen lists the demo logins, and shared logins cannot have their password
| changed.
*/

it('marks the page only in demo mode', function (bool $demo): void {
    config(['khata.demo' => $demo]);
    // CI's PHP job does not build the front end; the page's asset tags are
    // not what this test is about.
    $this->withoutVite();

    $response = $this->get('/login')->assertOk();

    $demo
        ? $response->assertSee('<meta name="khata-demo" content="1">', escape: false)
        : $response->assertDontSee('khata-demo');
})->with([true, false]);

it('refuses password changes in demo mode', function (): void {
    config(['khata.demo' => true]);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->memberOf($tenant, TenantRole::Owner)->create();

    $this->actingAs($user)->postJson('/api/v1/auth/password', [
        'current_password' => 'password',
        'password' => 'a-much-longer-secret',
        'password_confirmation' => 'a-much-longer-secret',
    ])->assertUnprocessable()->assertJsonPath('code', 'demo_password_locked');

    expect(Hash::check('password', $user->fresh()?->password ?? ''))->toBeTrue();
});
