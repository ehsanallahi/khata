<?php

declare(strict_types=1);

use App\Exceptions\DomainRuleViolation;
use App\Http\Middleware\EnforceIdempotency;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use RaviStack\Ledger\Exceptions\LedgerException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    // Listeners are registered explicitly (LedgerServiceProvider). Discovery
    // would register them a second time, and a balance projection that runs
    // twice double-counts every posting.
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA cookie authentication: session + CSRF on API requests
        // that come from the SPA's own origin.
        $middleware->statefulApi();

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'idempotent' => EnforceIdempotency::class,
        ]);

        // The tenant must be known before route model binding runs, or the
        // binding query would hit the tenant scope with no tenant set.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveTenant::class,
        );

        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (DomainRuleViolation $e): JsonResponse => new JsonResponse(
            ['message' => $e->getMessage(), 'code' => $e->errorCode()],
            $e->status(),
        ));

        // Ledger package rules (unbalanced entry, closed period, posted entry
        // edited, ...) render the same way. The package cannot extend the
        // app's exception class, so it gets its own renderer.
        $exceptions->render(fn (LedgerException $e): JsonResponse => new JsonResponse(
            ['message' => $e->getMessage(), 'code' => $e->errorCode()],
            422,
        ));

        $exceptions->dontReport([DomainRuleViolation::class, LedgerException::class]);
    })->create();
