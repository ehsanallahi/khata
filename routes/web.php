<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// The SPA shell. Every non-API path returns it; Vue Router takes over (§2).
Route::view('/{path?}', 'app')
    ->where('path', '^(?!api/|sanctum/|up$).*$')
    ->name('spa');
