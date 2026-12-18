<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\SessionKeys;

/*
| Sanctum SPA cookie authentication (SRS §2, §7): POST /auth/login,
| POST /auth/logout, GET /auth/me, and switching the active tenant.
*/

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['name' => 'Acme Traders']);
    $this->user = User::factory()
        ->memberOf($this->tenant, TenantRole::Accountant)
        ->create(['email' => 'ada@example.test']);
});

describe('login', function (): void {
    it('starts a session and activates the user\'s first tenant', function (): void {
        $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.type', 'users')
            ->assertJsonPath('data.id', (string) $this->user->id)
            ->assertJsonPath('data.attributes.active_tenant_id', $this->tenant->id)
            ->assertJsonPath('data.attributes.tenants.0.name', 'Acme Traders')
            ->assertJsonPath('data.attributes.tenants.0.role', 'accountant')
            ->assertSessionHas(SessionKeys::TENANT_ID, $this->tenant->id);

        $this->assertAuthenticatedAs($this->user);
    });

    it('rejects a wrong password with a field error', function (): void {
        $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.test', 'password' => 'nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest();
    });

    it('validates the payload', function (): void {
        $this->postJson('/api/v1/auth/login', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    });

    it('logs in a user with no tenants but activates none', function (): void {
        User::factory()->create(['email' => 'loner@example.test']);

        $this->postJson('/api/v1/auth/login', ['email' => 'loner@example.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.attributes.active_tenant_id', null)
            ->assertJsonPath('data.attributes.tenants', [])
            ->assertSessionMissing(SessionKeys::TENANT_ID);
    });

    it('is rate limited per email and IP', function (): void {
        foreach (range(1, 5) as $_) {
            $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.test', 'password' => 'nope'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.test', 'password' => 'password'])
            ->assertTooManyRequests();
    });
});

describe('me', function (): void {
    it('returns 401 for a guest', function (): void {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    });

    it('returns the user, their tenants and the active one', function (): void {
        $other = Tenant::factory()->create(['name' => 'Zed Holdings']);
        $other->users()->attach($this->user->id, ['role' => TenantRole::Owner->value]);

        $this->actingAsMember($this->user, $this->tenant)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.attributes.email', 'ada@example.test')
            ->assertJsonPath('data.attributes.active_tenant_id', $this->tenant->id)
            ->assertJsonCount(2, 'data.attributes.tenants')
            ->assertJsonPath('data.attributes.tenants.1.name', 'Zed Holdings')
            ->assertJsonPath('data.attributes.tenants.1.role', 'owner');
    });

    it('never exposes the password hash', function (): void {
        $this->actingAsMember($this->user, $this->tenant)
            ->getJson('/api/v1/auth/me')
            ->assertJsonMissingPath('data.attributes.password');
    });
});

describe('switching tenant', function (): void {
    it('switches to another tenant the user belongs to', function (): void {
        $other = Tenant::factory()->create();
        $other->users()->attach($this->user->id, ['role' => TenantRole::Viewer->value]);

        $this->actingAsMember($this->user, $this->tenant)
            ->postJson('/api/v1/auth/tenant', ['tenant_id' => $other->id])
            ->assertOk()
            ->assertJsonPath('data.attributes.active_tenant_id', $other->id)
            ->assertSessionHas(SessionKeys::TENANT_ID, $other->id);
    });

    it('refuses a tenant the user does not belong to, with a stable code', function (): void {
        $stranger = Tenant::factory()->create();

        $this->actingAsMember($this->user, $this->tenant)
            ->postJson('/api/v1/auth/tenant', ['tenant_id' => $stranger->id])
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'You are not a member of that organisation.',
                'code' => 'not_a_tenant_member',
            ])
            ->assertSessionHas(SessionKeys::TENANT_ID, $this->tenant->id);
    });
});

describe('logout', function (): void {
    it('ends the session', function (): void {
        $this->actingAsMember($this->user, $this->tenant)
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->assertGuest('web');
    });
});
