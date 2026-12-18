<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;

/*
| All routes here are prefixed /api/v1 (bootstrap/app.php).
|
| Route groups:
|   guest        — login only, rate limited
|   auth         — authenticated, no tenant required (session, tenant switch)
|   auth+tenant  — everything tenant-owned. New resource routes go here, and
|                  tests/Feature/Tenancy/RouteIsolationTest.php fails until each
|                  one has a cross-tenant case.
*/

Route::post('auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('auth.login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/tenant', [AuthController::class, 'switchTenant'])->name('auth.tenant');

    Route::middleware('tenant')->group(function (): void {
        // Tenant-owned resources arrive from phase 2 onward.
    });
});
