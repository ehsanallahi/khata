<?php

declare(strict_types=1);

use App\Actions\Journal\CreateDraftEntry;
use App\Ledger\EntryInput;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RaviStack\Ledger\Money\Currency;
use Tests\Support\Ledger\LedgerFixtures;

/*
| SRS §9 invariant test 6 — posted entries are immutable.
|
| PATCH and DELETE on a posted entry return 422 with a stable code; the only
| route that does anything to a posted entry is reverse, which creates a new
| one. Underneath, the database refuses any UPDATE or DELETE of a posted
| entry or its lines, and any new line on a posted entry.
*/

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->user);
    LedgerFixtures::actAs($this->tenant);
    $this->entry = LedgerFixtures::post(10_000);
});

function snapshot(JournalEntry $entry): array
{
    return [
        'entry' => (array) DB::table('journal_entries')->where('id', $entry->id)->first(),
        'lines' => DB::table('journal_lines')->where('journal_entry_id', $entry->id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
    ];
}

describe('through the API', function (): void {
    it('answers PATCH on a posted entry with 422 entry_not_draft and changes nothing', function (): void {
        $before = snapshot($this->entry);

        $this->actingAsMember($this->user, $this->tenant)
            ->patchJson("/api/v1/journal-entries/{$this->entry->id}", LedgerFixtures::payload(99_999))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'entry_not_draft');

        expect(snapshot($this->entry))->toBe($before);
    });

    it('answers DELETE on a posted entry with 422 entry_not_draft and deletes nothing', function (): void {
        $before = snapshot($this->entry);

        $this->actingAsMember($this->user, $this->tenant)
            ->deleteJson("/api/v1/journal-entries/{$this->entry->id}")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'entry_not_draft');

        expect(snapshot($this->entry))->toBe($before);
    });

    it('answers a second post of the same entry with 422 entry_not_draft', function (): void {
        $this->actingAsMember($this->user, $this->tenant)
            ->postJson("/api/v1/journal-entries/{$this->entry->id}/post")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'entry_not_draft');
    });

    it('leaves the original untouched when it is reversed', function (): void {
        $before = snapshot($this->entry);

        $this->actingAsMember($this->user, $this->tenant)
            ->postJson("/api/v1/journal-entries/{$this->entry->id}/reverse")
            ->assertCreated();

        expect(snapshot($this->entry))->toBe($before);
    });

    it('exposes no write route for a posted entry other than reverse', function (): void {
        // Every route that takes a journal entry id and is not a read.
        $writes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('journalEntry', $r->parameterNames(), true))
            ->reject(fn ($r) => in_array('GET', $r->methods(), true))
            ->map(fn ($r) => $r->getName())
            ->sort()->values()->all();

        // update/destroy/post refuse posted entries (asserted above); reverse
        // never modifies its target. A new route here needs the same proof.
        expect($writes)->toBe([
            'journal-entries.destroy',
            'journal-entries.post',
            'journal-entries.reverse',
            'journal-entries.update',
        ]);
    });
});

describe('in the database', function (): void {
    it('refuses to update a posted entry', function (string $column, mixed $value): void {
        DB::table('journal_entries')->where('id', $this->entry->id)->update([$column => $value]);
    })->throws(QueryException::class, 'entry_not_draft')->with([
        ['description', 'rewritten'],
        ['entry_date', '2026-07-16'],
        ['status', 'draft'],
    ]);

    it('refuses to delete a posted entry', function (): void {
        DB::table('journal_entries')->where('id', $this->entry->id)->delete();
    })->throws(QueryException::class, 'entry_not_draft');

    it('refuses to change a posted entry\'s line', function (): void {
        DB::table('journal_lines')->where('journal_entry_id', $this->entry->id)->limit(1)->update(['memo' => 'edited']);
    })->throws(QueryException::class, 'entry_not_draft');

    it('refuses to delete a posted entry\'s line', function (): void {
        DB::table('journal_lines')->where('journal_entry_id', $this->entry->id)->delete();
    })->throws(QueryException::class, 'entry_not_draft');

    it('refuses to add a line to a posted entry', function (): void {
        DB::table('journal_lines')->insert([
            'tenant_id' => $this->tenant->id,
            'journal_entry_id' => $this->entry->id,
            'account_id' => LedgerFixtures::account('1110'),
            'line_number' => 99,
            'debit_minor' => 0, 'credit_minor' => 0, 'base_debit_minor' => 0, 'base_credit_minor' => 0,
            'currency' => 'USD',
        ]);
    })->throws(QueryException::class, 'entry_not_draft');

    it('lets drafts be edited and deleted freely', function (): void {
        $draft = app(CreateDraftEntry::class)->execute(
            EntryInput::toEntry(LedgerFixtures::payload(), new Currency('USD')),
        );

        DB::table('journal_entries')->where('id', $draft->id)->update(['description' => 'edited']);
        DB::table('journal_lines')->where('journal_entry_id', $draft->id)->delete();
        DB::table('journal_entries')->where('id', $draft->id)->delete();

        expect(JournalEntry::query()->find($draft->id))->toBeNull();
    });
});
