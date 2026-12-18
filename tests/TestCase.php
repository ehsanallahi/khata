<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\SessionKeys;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum only starts a session for requests from a stateful origin,
        // which is what the SPA sends. Make every test request look like it.
        $this->withHeader('Referer', (string) config('app.url'));
    }

    /**
     * Authenticate as the user with the given tenant active in the session.
     */
    protected function actingAsMember(User $user, Tenant $tenant): static
    {
        return $this->actingAs($user)->withSession([SessionKeys::TENANT_ID => $tenant->id]);
    }
}
