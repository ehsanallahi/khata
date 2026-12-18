<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Support\Tenancy\IsolationCases;
use Tests\Support\Tenancy\Probe;
use Tests\Support\Tenancy\ProbeSchema;

/*
| SRS §9 invariant test 8: for every resource route, a user of tenant A
| receives 404 or 403 for tenant B's record. Driven from the route list so a
| new route cannot be added without a case in IsolationCases.
*/

beforeEach(function (): void {
    ProbeSchema::create();

    Route::middleware(['api', 'auth:sanctum', 'tenant'])
        ->get('/api/v1/_testing/probes/{probe}', fn (Probe $probe): array => ['id' => $probe->id])
        ->name('testing.probes.show');
});

/**
 * @return list<RoutingRoute>
 */
function apiRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/'))
        ->values()
        ->all();
}

function isTenantScoped(RoutingRoute $route): bool
{
    return in_array('tenant', $route->gatherMiddleware(), true);
}

it('has an isolation case for every tenant-scoped route that takes a parameter', function (): void {
    $routes = collect(apiRoutes())
        ->filter(fn (RoutingRoute $route): bool => isTenantScoped($route) && $route->parameterNames() !== [])
        ->map(fn (RoutingRoute $route): string => (string) $route->getName())
        ->values();

    $missing = $routes->diff(array_keys(IsolationCases::all()))->values()->all();

    expect($routes)->not->toBeEmpty()
        ->and($missing)->toBe([], 'Add these routes to tests/Support/Tenancy/IsolationCases.php');
});

it('puts every parameterised API route behind the tenant middleware', function (): void {
    // Routes that address a record by id but are not tenant-owned. Keep short.
    $allowed = [];

    $unscoped = collect(apiRoutes())
        ->filter(fn (RoutingRoute $route): bool => $route->parameterNames() !== [] && ! isTenantScoped($route))
        ->map(fn (RoutingRoute $route): string => $route->methods()[0].' '.$route->uri())
        ->reject(fn (string $route): bool => in_array($route, $allowed, true))
        ->values()
        ->all();

    expect($unscoped)->toBe([]);
});

it('requires authentication on every API route except login', function (): void {
    $public = ['auth.login'];

    $unauthenticated = collect(apiRoutes())
        ->reject(fn (RoutingRoute $route): bool => in_array($route->getName(), $public, true))
        ->reject(fn (RoutingRoute $route): bool => in_array('auth:sanctum', $route->gatherMiddleware(), true))
        ->map(fn (RoutingRoute $route): string => $route->methods()[0].' '.$route->uri())
        ->values()
        ->all();

    expect($unauthenticated)->toBe([]);
});

it('denies a user of one tenant access to another tenant\'s record', function (string $routeName): void {
    $mine = Tenant::factory()->create();
    $theirs = Tenant::factory()->create();
    $user = User::factory()->memberOf($mine)->create();

    $case = IsolationCases::all()[$routeName]($theirs);

    $response = $this->actingAsMember($user, $mine)->json($case[0], $case[1], $case[2] ?? []);

    expect($response->status())->toBeIn([403, 404]);
})->with(fn (): array => array_keys(IsolationCases::all()));

it('lets a member reach their own tenant\'s record through the same route', function (): void {
    $mine = Tenant::factory()->create();
    $user = User::factory()->memberOf($mine)->create();

    [$method, $uri] = IsolationCases::all()['testing.probes.show']($mine);

    $this->actingAsMember($user, $mine)->json($method, $uri)->assertOk();
});

it('rejects a tenant-scoped request with no active tenant in the session', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->memberOf($tenant)->create();

    [$method, $uri] = IsolationCases::all()['testing.probes.show']($tenant);

    $this->actingAs($user)->json($method, $uri)
        ->assertForbidden()
        ->assertJson(['code' => 'no_active_tenant']);
});

it('rejects a session naming a tenant the user is not a member of', function (): void {
    $mine = Tenant::factory()->create();
    $theirs = Tenant::factory()->create();
    $user = User::factory()->memberOf($mine)->create();

    [$method, $uri] = IsolationCases::all()['testing.probes.show']($theirs);

    $this->actingAsMember($user, $theirs)->json($method, $uri)
        ->assertForbidden()
        ->assertJson(['code' => 'no_active_tenant']);
});
