<?php

declare(strict_types=1);

namespace App\Ledger\Adapters;

use App\Enums\EntryStatus;
use App\Ledger\EntryMapper;
use App\Models\JournalEntry as JournalEntryModel;
use App\Support\DocumentSequences;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Facades\Date;
use LogicException;
use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Posting\Ports\Journal;
use RaviStack\Ledger\Posting\Views\StoredEntry;

final readonly class EloquentJournal implements Journal
{
    public function __construct(
        private TenantContext $context,
        private DocumentSequences $sequences,
        private EntryMapper $mapper,
        private AuthFactory $auth,
    ) {}

    public function insertDraft(JournalEntry $entry): int
    {
        $userId = $this->auth->guard()->id();

        $model = JournalEntryModel::query()->create([
            ...$this->mapper->headerAttributes($entry),
            'status' => EntryStatus::Draft,
            'created_by' => is_int($userId) ? $userId : null,
        ]);

        $this->mapper->insertLines($model, $entry);

        return $model->id;
    }

    public function nextEntryNumber(): int
    {
        return $this->sequences->next('journal_entry');
    }

    public function markPosted(int $entryId, int $periodId, int $entryNumber): void
    {
        $updated = JournalEntryModel::query()
            ->whereKey($entryId)
            ->where('status', EntryStatus::Draft->value)
            ->update([
                'status' => EntryStatus::Posted->value,
                'period_id' => $periodId,
                'entry_number' => $entryNumber,
                'posted_at' => Date::now(),
            ]);

        if ($updated !== 1) {
            throw new LogicException("Journal entry {$entryId} was not a draft when it was marked posted.");
        }
    }

    public function find(int $entryId): ?StoredEntry
    {
        $model = JournalEntryModel::query()
            ->with('lines')
            ->withExists('reversal')
            ->find($entryId);

        if ($model === null) {
            return null;
        }

        return new StoredEntry(
            $model->id,
            $model->isPosted(),
            (bool) $model->getAttribute('reversal_exists'),
            $this->mapper->toDomain($model, $this->context->tenant()->base_currency),
        );
    }
}
