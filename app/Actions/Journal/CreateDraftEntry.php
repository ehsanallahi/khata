<?php

declare(strict_types=1);

namespace App\Actions\Journal;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\JournalEntry as JournalEntryModel;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Posting\Ports\Journal;

/**
 * FR-2.2: entries save as draft first. A draft must still balance (FR-2.1) —
 * the domain object refuses to exist otherwise — but it does not touch
 * balances and its accounts and period are only checked when it is posted.
 */
final readonly class CreateDraftEntry
{
    public function __construct(
        private Journal $journal,
        private AuditLogger $audit,
    ) {}

    public function execute(JournalEntry $entry): JournalEntryModel
    {
        return DB::transaction(function () use ($entry): JournalEntryModel {
            $model = JournalEntryModel::query()->findOrFail($this->journal->insertDraft($entry));

            $this->audit->record(AuditEvent::Created, $model, null, $model->auditSnapshot());

            return $model;
        });
    }
}
