<?php

declare(strict_types=1);

namespace App\Actions\Journal;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Ledger\EntryMapper;
use App\Models\JournalEntry as JournalEntryModel;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Exceptions\EntryNotDraft;
use RaviStack\Ledger\Journal\JournalEntry;

/**
 * Replaces a draft's header and lines. A posted entry is refused here with
 * entry_not_draft, and by a database trigger if anything gets past this.
 */
final readonly class UpdateDraftEntry
{
    public function __construct(
        private EntryMapper $mapper,
        private AuditLogger $audit,
    ) {}

    public function execute(JournalEntryModel $model, JournalEntry $entry): JournalEntryModel
    {
        return DB::transaction(function () use ($model, $entry): JournalEntryModel {
            $locked = JournalEntryModel::query()->lockForUpdate()->findOrFail($model->id);

            if ($locked->isPosted()) {
                throw new EntryNotDraft($locked->id);
            }

            $before = $locked->auditSnapshot();

            $locked->lines()->delete();
            $locked->update($this->mapper->headerAttributes($entry));
            $this->mapper->insertLines($locked, $entry);

            $locked->refresh();
            $this->audit->record(AuditEvent::Updated, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
