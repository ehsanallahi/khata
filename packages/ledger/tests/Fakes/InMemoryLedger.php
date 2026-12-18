<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Tests\Fakes;

use DateTimeImmutable;
use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Period\DateRange;
use RaviStack\Ledger\Period\PeriodStatus;
use RaviStack\Ledger\Posting\Ports\Accounts;
use RaviStack\Ledger\Posting\Ports\Journal;
use RaviStack\Ledger\Posting\Ports\Periods;
use RaviStack\Ledger\Posting\Views\AccountView;
use RaviStack\Ledger\Posting\Views\PeriodView;
use RaviStack\Ledger\Posting\Views\StoredEntry;

/**
 * All three posting ports in memory, for testing the Poster without a
 * database or a framework.
 */
final class InMemoryLedger implements Accounts, Journal, Periods
{
    /** @var array<int, array{range: DateRange, status: PeriodStatus}> */
    public array $periods = [];

    /** @var array<int, AccountView> */
    public array $accounts = [];

    /** @var array<int, array{entry: JournalEntry, posted: bool, periodId: ?int, number: ?int}> */
    public array $entries = [];

    private int $lastNumber = 0;

    public function addPeriod(int $id, string $start, string $end, PeriodStatus $status = PeriodStatus::Open): void
    {
        $this->periods[$id] = ['range' => new DateRange(new DateTimeImmutable($start), new DateTimeImmutable($end)), 'status' => $status];
    }

    public function addAccount(AccountView $account): void
    {
        $this->accounts[$account->id] = $account;
    }

    public function periodFor(DateTimeImmutable $date): ?PeriodView
    {
        foreach ($this->periods as $id => $period) {
            if ($period['range']->contains($date)) {
                return new PeriodView($id, $period['status']);
            }
        }

        return null;
    }

    public function findMany(array $ids): array
    {
        return array_intersect_key($this->accounts, array_flip($ids));
    }

    public function insertDraft(JournalEntry $entry): int
    {
        $id = count($this->entries) + 1;
        $this->entries[$id] = ['entry' => $entry, 'posted' => false, 'periodId' => null, 'number' => null];

        return $id;
    }

    public function nextEntryNumber(): int
    {
        return ++$this->lastNumber;
    }

    public function markPosted(int $entryId, int $periodId, int $entryNumber): void
    {
        $stored = $this->entries[$entryId] ?? throw new \LogicException("No entry {$entryId}.");

        $this->entries[$entryId] = ['entry' => $stored['entry'], 'posted' => true, 'periodId' => $periodId, 'number' => $entryNumber];
    }

    public function find(int $entryId): ?StoredEntry
    {
        if (! isset($this->entries[$entryId])) {
            return null;
        }

        $reversed = false;
        foreach ($this->entries as $candidate) {
            if ($candidate['entry']->reversesEntryId === $entryId) {
                $reversed = true;
            }
        }

        $stored = $this->entries[$entryId];

        return new StoredEntry($entryId, $stored['posted'], $reversed, $stored['entry']);
    }
}
