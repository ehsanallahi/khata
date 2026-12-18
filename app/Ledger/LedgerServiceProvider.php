<?php

declare(strict_types=1);

namespace App\Ledger;

use App\Ledger\Adapters\EloquentAccounts;
use App\Ledger\Adapters\EloquentJournal;
use App\Ledger\Adapters\EloquentPeriods;
use App\Ledger\Events\JournalEntryPosted;
use App\Listeners\ProjectAccountBalances;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use RaviStack\Ledger\Posting\Ports\Accounts;
use RaviStack\Ledger\Posting\Ports\Journal;
use RaviStack\Ledger\Posting\Ports\Periods;
use RaviStack\Ledger\Posting\Poster;

/**
 * Wires the framework-free ledger package to Eloquent.
 */
final class LedgerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Periods::class, EloquentPeriods::class);
        $this->app->bind(Accounts::class, EloquentAccounts::class);
        $this->app->bind(Journal::class, EloquentJournal::class);
        $this->app->bind(Poster::class);
    }

    public function boot(): void
    {
        Event::listen(JournalEntryPosted::class, ProjectAccountBalances::class);
    }
}
