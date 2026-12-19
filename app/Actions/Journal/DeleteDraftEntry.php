<?php

declare(strict_types=1);

namespace App\Actions\Journal;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\JournalEntry as JournalEntryModel;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Exceptions\EntryNotDraft;

/**
 * Drafts may be deleted freely (FR-2.2); posted entries never (§3 inv. 2).
 */
final readonly class DeleteDraftEntry
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(JournalEntryModel $model): void
    {
        DB::transaction(function () use ($model): void {
            $locked = JournalEntryModel::query()->lockForUpdate()->findOrFail($model->id);

            if ($locked->isPosted()) {
                throw new EntryNotDraft($locked->id);
            }

            $this->audit->record(AuditEvent::Deleted, $locked, $locked->auditSnapshot(), null);

            $locked->lines()->delete();
            $locked->delete();
        });
    }
}
