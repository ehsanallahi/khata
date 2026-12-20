<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/*
| A signed-in user changes their own password: POST /auth/password.
*/

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->user = User::factory()
        ->memberOf($this->tenant, TenantRole::Viewer)
        ->create(['email' => 'ada@example.test']);

    $this->change = fn (array $body) => $this->actingAs($this->user)->postJson('/api/v1/auth/password', $body);
});

it('changes the password, and only the new one signs in afterwards', function (): void {
    $oldToken = $this->user->remember_token;

    ($this->change)([
        'current_password' => 'password',
        'password' => 'a-much-longer-secret',
        'password_confirmation' => 'a-much-longer-secret',
    ])->assertNoContent();

    $user = $this->user->fresh();
    expect(Hash::check('a-much-longer-secret', $user?->password ?? ''))->toBeTrue()
        ->and($user?->remember_token)->not->toBe($oldToken);

    // Still signed in here.
    $this->getJson('/api/v1/auth/me')->assertOk();

    $this->postJson('/api/v1/auth/logout')->assertNoContent();
    $this->app['auth']->forgetGuards();

    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.test', 'password' => 'password'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.test', 'password' => 'a-much-longer-secret'])->assertOk();
});

it('is open to every role, not only writers', function (): void {
    // The beforeEach user is a viewer.
    ($this->change)(['current_password' => 'password', 'password' => 'viewer-new-secret', 'password_confirmation' => 'viewer-new-secret'])
        ->assertNoContent();
});

it('refuses and changes nothing when', function (array $body, string $field): void {
    ($this->change)($body)->assertUnprocessable()->assertJsonValidationErrors([$field]);

    expect(Hash::check('password', $this->user->fresh()?->password ?? ''))->toBeTrue();
})->with([
    'the current password is wrong' => [['current_password' => 'wrong', 'password' => 'a-much-longer-secret', 'password_confirmation' => 'a-much-longer-secret'], 'current_password'],
    'the confirmation differs' => [['current_password' => 'password', 'password' => 'a-much-longer-secret', 'password_confirmation' => 'something-else-1'], 'password'],
    'the new one is too short' => [['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'the new one is the same' => [['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'], 'password'],
]);

it('needs a signed-in user', function (): void {
    $this->postJson('/api/v1/auth/password', ['current_password' => 'password', 'password' => 'a-much-longer-secret', 'password_confirmation' => 'a-much-longer-secret'])
        ->assertUnauthorized();
});

it('limits attempts, so the current password cannot be guessed', function (): void {
    foreach (range(1, 6) as $_) {
        ($this->change)(['current_password' => 'wrong', 'password' => 'a-much-longer-secret', 'password_confirmation' => 'a-much-longer-secret'])
            ->assertUnprocessable();
    }

    ($this->change)(['current_password' => 'password', 'password' => 'a-much-longer-secret', 'password_confirmation' => 'a-much-longer-secret'])
        ->assertTooManyRequests();
});
