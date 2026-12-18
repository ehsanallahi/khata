<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\SessionKeys;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum only starts a session for requests from a stateful origin,
        // which is what the SPA sends. Make every test request look like it.
        $this->withHeader('Referer', (string) config('app.url'));

        // A fixed "today", so fiscal years and default dates are predictable.
        $this->travelTo(CarbonImmutable::parse('2026-07-15 10:00:00', 'UTC'));

        // RefreshDatabase wraps each test in a transaction that never
        // commits, so deferred constraint triggers would never fire. Make
        // them immediate: every posting in every feature test is then also
        // checked by the database's balance trigger, statement by statement.
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            DB::statement('set constraints all immediate');
        }
    }

    /**
     * Authenticate as the user with the given tenant active in the session.
     */
    protected function actingAsMember(User $user, Tenant $tenant): static
    {
        return $this->actingAs($user)->withSession([SessionKeys::TENANT_ID => $tenant->id]);
    }
}
