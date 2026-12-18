<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\JournalEntryController;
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
        Route::get('journal-entries', [JournalEntryController::class, 'index'])->name('journal-entries.index');
        Route::post('journal-entries', [JournalEntryController::class, 'store'])->name('journal-entries.store');
        Route::get('journal-entries/{journalEntry}', [JournalEntryController::class, 'show'])->name('journal-entries.show');
        Route::patch('journal-entries/{journalEntry}', [JournalEntryController::class, 'update'])->name('journal-entries.update');
        Route::delete('journal-entries/{journalEntry}', [JournalEntryController::class, 'destroy'])->name('journal-entries.destroy');
        Route::post('journal-entries/{journalEntry}/post', [JournalEntryController::class, 'post'])->name('journal-entries.post');
        Route::post('journal-entries/{journalEntry}/reverse', [JournalEntryController::class, 'reverse'])->name('journal-entries.reverse');
    });
});
