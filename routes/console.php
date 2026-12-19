<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

// FR-9.3: nightly drift check of the balance cache. A non-zero exit is a
// failed scheduled task, surfaced as a failure rather than silently fixed.
Schedule::command('ledger:balances')->dailyAt('02:00')->withoutOverlapping();

// FR-8.3: daily rates, after the ECB publishes (about 16:00 CET), only when a
// provider is configured.
Schedule::command('rates:fetch')->dailyAt('17:30')->timezone('Europe/Berlin')
    ->when(fn (): bool => config('khata.rates.provider') !== null)
    ->withoutOverlapping();

// §7: idempotency keys protect against retries within minutes, not forever.
// Pruning also frees a key whose request died before recording a response.
Schedule::call(fn () => DB::table('idempotency_keys')->where('created_at', '<', now()->subDay())->delete())
    ->name('prune-idempotency-keys')
    ->daily();
