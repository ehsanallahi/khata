<?php

declare(strict_types=1);

use App\Actions\Journal\CreateDraftEntry;
use App\Actions\Journal\PostDraftEntry;
use App\Actions\Journal\PostJournalEntry;
use App\Actions\Journal\ReverseJournalEntry;
use App\Actions\Periods\TransitionPeriod;
use App\Ledger\EntryInput;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Exceptions\InvalidPeriodTransition;
use RaviStack\Ledger\Exceptions\PeriodNotOpen;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Period\PeriodStatus;
use Tests\Support\Ledger\LedgerFixtures;

/*
| SRS §9 invariant test 7 — closed periods reject postings.
|
| Every posting path is a case in the dataset below, and each is run against
| a closed and a locked period. Later modules (invoice issue, bill approval,
| payments, bank matches) add their posting path here as a new case.
*/

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->user);
    LedgerFixtures::actAs($this->tenant);
});

/**
 * Each path attempts a posting dated 2026-03-15 and returns a callable that
 * performs it. Setup that must succeed (e.g. posting an original to reverse)
 * happens before the period is closed.
 *
 * @return array<string, array{Closure(): Closure(): mixed}>
 */
function postingPaths(): array
{
    return [
        'post a new entry (PostJournalEntry, used by every module)' => [fn () => function () {
            return app(PostJournalEntry::class)->execute(
                EntryInput::toEntry(LedgerFixtures::payload(date: '2026-03-15'), new Currency('USD')),
            );
        }],
        'post a draft (POST /journal-entries/{id}/post)' => [function () {
            $draft = app(CreateDraftEntry::class)->execute(
                EntryInput::toEntry(LedgerFixtures::payload(date: '2026-03-15'), new Currency('USD')),
            );

            return fn () => app(PostDraftEntry::class)->execute($draft);
        }],
        'reverse into the period (POST /journal-entries/{id}/reverse)' => [function () {
            $original = LedgerFixtures::post(5_000, '2026-02-10');

            return fn () => app(ReverseJournalEntry::class)->execute($original, new DateTimeImmutable('2026-03-15'));
        }],
    ];
}

it('rejects every posting path into a closed or locked period', function (Closure $path, PeriodStatus $status): void {
    $attempt = $path();
    app(TransitionPeriod::class)->execute(LedgerFixtures::period('2026-03-15'), $status);
    $postedBefore = JournalEntry::query()->where('status', 'posted')->count();

    expect($attempt)->toThrow(PeriodNotOpen::class)
        ->and(JournalEntry::query()->where('status', 'posted')->count())->toBe($postedBefore);
})->with(postingPaths())->with([PeriodStatus::Closed, PeriodStatus::Locked])->group('invariants');

it('rejects a posting into a closed period over HTTP with a stable code', function (): void {
    app(TransitionPeriod::class)->execute(LedgerFixtures::period('2026-03-15'), PeriodStatus::Closed);

    $draftId = $this->actingAsMember($this->user, $this->tenant)
        ->postJson('/api/v1/journal-entries', LedgerFixtures::payload(date: '2026-03-15'))
        ->assertCreated()
        ->json('data.id');

    $this->postJson("/api/v1/journal-entries/{$draftId}/post")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'period_not_open');
})->group('invariants');

it('posts again once a closed period is reopened, but never once it is locked', function (): void {
    $period = LedgerFixtures::period('2026-03-15');
    $transition = app(TransitionPeriod::class);

    $transition->execute($period, PeriodStatus::Closed);
    $transition->execute($period, PeriodStatus::Open);
    expect(LedgerFixtures::post(1_000, '2026-03-15')->isPosted())->toBeTrue();

    $transition->execute($period, PeriodStatus::Locked);
    expect(fn () => $transition->execute($period, PeriodStatus::Open))
        ->toThrow(InvalidPeriodTransition::class);
})->group('invariants');

it('is backed by the database: flipping a draft to posted in a closed period with raw SQL fails', function (): void {
    $draft = app(CreateDraftEntry::class)->execute(
        EntryInput::toEntry(LedgerFixtures::payload(date: '2026-03-15'), new Currency('USD')),
    );
    $period = LedgerFixtures::period('2026-03-15');
    DB::table('periods')->where('id', $period->id)->update(['status' => 'closed']);

    DB::table('journal_entries')->where('id', $draft->id)->update([
        'status' => 'posted', 'period_id' => $period->id, 'entry_number' => 1, 'posted_at' => now(),
    ]);
})->throws(QueryException::class, 'period_not_open')->group('invariants');

it('is backed by the database: an entry cannot be posted into a period that does not contain its date', function (): void {
    $draft = app(CreateDraftEntry::class)->execute(
        EntryInput::toEntry(LedgerFixtures::payload(date: '2026-03-15'), new Currency('USD')),
    );

    DB::table('journal_entries')->where('id', $draft->id)->update([
        'status' => 'posted', 'period_id' => LedgerFixtures::period('2026-07-15')->id, 'entry_number' => 1, 'posted_at' => now(),
    ]);
})->throws(QueryException::class, 'period_not_open')->group('invariants');

it('is backed by the database: a locked period cannot be unlocked with raw SQL', function (): void {
    $period = LedgerFixtures::period('2026-03-15');
    app(TransitionPeriod::class)->execute($period, PeriodStatus::Locked);

    DB::table('periods')->where('id', $period->id)->update(['status' => 'open']);
})->throws(QueryException::class, 'invalid_period_transition')->group('invariants');
