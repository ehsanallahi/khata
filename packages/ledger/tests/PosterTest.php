<?php

declare(strict_types=1);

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
use RaviStack\Ledger\Journal\JournalLine;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;
use RaviStack\Ledger\Period\PeriodStatus;
use RaviStack\Ledger\Posting\Poster;
use RaviStack\Ledger\Posting\Views\AccountView;
use RaviStack\Ledger\Tests\Fakes\InMemoryLedger;

function simpleEntry(string $date = '2026-07-15', int $debit = 1, int $credit = 2, ?Money $amount = null): JournalEntry
{
    $amount ??= Money::of(1000, 'USD');

    return new JournalEntry(new Currency('USD'), new DateTimeImmutable($date), 'Test', [
        JournalLine::debit($debit, $amount),
        JournalLine::credit($credit, $amount),
    ], SourceRef::manual());
}

beforeEach(function (): void {
    $this->ledger = new InMemoryLedger;
    $this->ledger->addPeriod(10, '2026-07-01', '2026-07-31');
    $this->ledger->addPeriod(11, '2026-08-01', '2026-08-31', PeriodStatus::Closed);
    $this->ledger->addPeriod(12, '2026-09-01', '2026-09-30', PeriodStatus::Locked);
    $this->ledger->addPeriod(13, '2026-10-01', '2026-10-31');
    $this->ledger->addAccount(new AccountView(1, postable: true, archived: false));
    $this->ledger->addAccount(new AccountView(2, postable: true, archived: false));
    $this->ledger->addAccount(new AccountView(3, postable: false, archived: false));
    $this->ledger->addAccount(new AccountView(4, postable: true, archived: true));
    $this->ledger->addAccount(new AccountView(5, postable: true, archived: false, currency: new Currency('EUR')));

    $this->poster = new Poster($this->ledger, $this->ledger, $this->ledger);
});

describe('post', function (): void {
    it('stores the entry, assigns its period and the next number, and marks it posted', function (): void {
        $first = $this->poster->post(simpleEntry());
        $second = $this->poster->post(simpleEntry('2026-10-02'));

        expect($first->periodId)->toBe(10)
            ->and($first->entryNumber)->toBe(1)
            ->and($second->entryNumber)->toBe(2)
            ->and($second->periodId)->toBe(13)
            ->and($this->ledger->entries[$first->entryId]['posted'])->toBeTrue();
    });

    it('rejects a date no period covers', function (): void {
        $this->poster->post(simpleEntry('2027-01-01'));
    })->throws(NoPeriodForDate::class);

    it('rejects closed and locked periods', function (string $date): void {
        $this->poster->post(simpleEntry($date));
    })->throws(PeriodNotOpen::class)->with(['closed' => '2026-08-15', 'locked' => '2026-09-15']);

    it('rejects an unknown account', function (): void {
        $this->poster->post(simpleEntry(credit: 99));
    })->throws(UnknownAccount::class);

    it('rejects a parent account', function (): void {
        $this->poster->post(simpleEntry(credit: 3));
    })->throws(AccountNotPostable::class);

    it('rejects an archived account', function (): void {
        $this->poster->post(simpleEntry(credit: 4));
    })->throws(AccountArchived::class);

    it('rejects a line in the wrong currency for a currency-restricted account', function (): void {
        $this->poster->post(simpleEntry(credit: 5));
    })->throws(AccountCurrencyMismatch::class);

    it('stores nothing when a rule fails', function (): void {
        try {
            $this->poster->post(simpleEntry('2026-08-15'));
        } catch (PeriodNotOpen) {
        }

        expect($this->ledger->entries)->toBe([]);
    });
});

describe('postDraft', function (): void {
    it('posts a stored draft', function (): void {
        $id = $this->ledger->insertDraft(simpleEntry());

        $result = $this->poster->postDraft($id);

        expect($result->entryId)->toBe($id)
            ->and($this->ledger->entries[$id]['posted'])->toBeTrue();
    });

    it('refuses to post an entry twice', function (): void {
        $result = $this->poster->post(simpleEntry());

        $this->poster->postDraft($result->entryId);
    })->throws(EntryNotDraft::class);

    it('re-checks the period at posting time', function (): void {
        $id = $this->ledger->insertDraft(simpleEntry('2026-08-15'));

        $this->poster->postDraft($id);
    })->throws(PeriodNotOpen::class);

    it('reports a missing draft', function (): void {
        $this->poster->postDraft(404);
    })->throws(EntryNotFound::class);
});

describe('reverse', function (): void {
    it('posts a mirrored entry linked to the original, leaving the original untouched', function (): void {
        $original = $this->poster->post(simpleEntry());
        $before = $this->ledger->entries[$original->entryId];

        $reversal = $this->poster->reverse($original->entryId, new DateTimeImmutable('2026-10-05'));
        $stored = $this->ledger->entries[$reversal->entryId]['entry'];

        expect($stored->reversesEntryId)->toBe($original->entryId)
            ->and($stored->lines[0]->accountId)->toBe(1)
            ->and($stored->lines[0]->isDebit())->toBeFalse()
            ->and($reversal->periodId)->toBe(13)
            ->and($this->ledger->entries[$original->entryId])->toBe($before)
            ->and($this->ledger->find($original->entryId)?->reversed)->toBeTrue();
    });

    it('reverses into an open period even when the original period is now closed', function (): void {
        $original = $this->poster->post(simpleEntry());
        $this->ledger->periods[10]['status'] = PeriodStatus::Closed;

        $reversal = $this->poster->reverse($original->entryId, new DateTimeImmutable('2026-10-05'));

        expect($reversal->periodId)->toBe(13);
    });

    it('refuses to reverse into a closed period', function (): void {
        $original = $this->poster->post(simpleEntry());

        $this->poster->reverse($original->entryId, new DateTimeImmutable('2026-08-05'));
    })->throws(PeriodNotOpen::class);

    it('refuses to reverse twice', function (): void {
        $original = $this->poster->post(simpleEntry());
        $this->poster->reverse($original->entryId, new DateTimeImmutable('2026-10-05'));

        $this->poster->reverse($original->entryId, new DateTimeImmutable('2026-10-06'));
    })->throws(EntryAlreadyReversed::class);

    it('refuses to reverse a draft', function (): void {
        $id = $this->ledger->insertDraft(simpleEntry());

        $this->poster->reverse($id, new DateTimeImmutable('2026-10-05'));
    })->throws(EntryNotPosted::class);
});
