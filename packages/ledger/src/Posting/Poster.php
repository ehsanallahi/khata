<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Posting;

use DateTimeImmutable;
use RaviStack\Ledger\Exceptions\AccountArchived;
use RaviStack\Ledger\Exceptions\AccountCurrencyMismatch;
use RaviStack\Ledger\Exceptions\AccountNotPostable;
use RaviStack\Ledger\Exceptions\EntryAlreadyReversed;
use RaviStack\Ledger\Exceptions\EntryNotDraft;
use RaviStack\Ledger\Exceptions\EntryNotFound;
use RaviStack\Ledger\Exceptions\EntryNotPosted;
use RaviStack\Ledger\Exceptions\NoPeriodForDate;
use RaviStack\Ledger\Exceptions\PeriodNotOpen;
use RaviStack\Ledger\Exceptions\UnknownAccount;
use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Posting\Ports\Accounts;
use RaviStack\Ledger\Posting\Ports\Journal;
use RaviStack\Ledger\Posting\Ports\Periods;
use RaviStack\Ledger\Posting\Views\PeriodView;

/**
 * The posting contract every module goes through (SRS §3 "Posting").
 *
 * Balance is already guaranteed by JournalEntry's constructor. This service
 * adds the rules that need the outside world — the period is open, every
 * account exists, is a leaf, is not archived and accepts the line's
 * currency — then stores the entry and marks it posted.
 *
 * Every method must run inside one database transaction opened by the
 * caller, so that nothing partial survives a failure. The ledger does not
 * open transactions itself; it does not know what a database is.
 */
final readonly class Poster
{
    public function __construct(
        private Periods $periods,
        private Accounts $accounts,
        private Journal $journal,
    ) {}

    public function post(JournalEntry $entry): PostingResult
    {
        $period = $this->assertPostable($entry);
        $entryId = $this->journal->insertDraft($entry);

        return $this->finalise($entryId, $period);
    }

    public function postDraft(int $entryId): PostingResult
    {
        $stored = $this->journal->find($entryId) ?? throw new EntryNotFound($entryId);

        if ($stored->posted) {
            throw new EntryNotDraft($entryId);
        }

        return $this->finalise($entryId, $this->assertPostable($stored->entry));
    }

    /**
     * Post the mirror image of a posted entry, dated $date, linked back to it.
     * The original is untouched; it reads as reversed because the reversal
     * points at it (SRS §3 invariant 2).
     */
    public function reverse(int $entryId, DateTimeImmutable $date, ?string $description = null): PostingResult
    {
        $stored = $this->journal->find($entryId) ?? throw new EntryNotFound($entryId);

        if (! $stored->posted) {
            throw new EntryNotPosted($entryId);
        }

        if ($stored->reversed) {
            throw new EntryAlreadyReversed($entryId);
        }

        return $this->post($stored->entry->reversal($entryId, $date, $description));
    }

    private function assertPostable(JournalEntry $entry): PeriodView
    {
        $period = $this->periods->periodFor($entry->date) ?? throw new NoPeriodForDate($entry->date);

        if (! $period->status->acceptsPostings()) {
            throw new PeriodNotOpen($entry->date, $period->status);
        }

        $accounts = $this->accounts->findMany($entry->accountIds());

        foreach ($entry->lines as $line) {
            $account = $accounts[$line->accountId] ?? throw new UnknownAccount($line->accountId);

            if (! $account->postable) {
                throw new AccountNotPostable($account->id);
            }

            if ($account->archived) {
                throw new AccountArchived($account->id);
            }

            if ($account->currency !== null && ! $account->currency->equals($line->amount->currency)) {
                throw new AccountCurrencyMismatch($account->id, $account->currency, $line->amount->currency);
            }
        }

        return $period;
    }

    private function finalise(int $entryId, PeriodView $period): PostingResult
    {
        $number = $this->journal->nextEntryNumber();
        $this->journal->markPosted($entryId, $period->id, $number);

        return new PostingResult($entryId, $number, $period->id);
    }
}
