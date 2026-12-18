<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Ledger\BalanceProjector;
use App\Ledger\Events\JournalEntryPosted;

/**
 * Keeps account_period_balances in step with the journal. Deliberately not
 * queued: it must commit or roll back with the posting.
 */
final readonly class ProjectAccountBalances
{
    public function __construct(private BalanceProjector $projector) {}

    public function handle(JournalEntryPosted $event): void
    {
        $this->projector->apply($event->tenantId, $event->entryId);
    }
}
