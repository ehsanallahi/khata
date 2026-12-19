<?php

declare(strict_types=1);

namespace App\Actions\Journal;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Ledger\Events\JournalEntryPosted;
use App\Models\JournalEntry as JournalEntryModel;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Posting\Poster;

final readonly class PostDraftEntry
{
    public function __construct(
        private Poster $poster,
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    public function execute(JournalEntryModel $model): JournalEntryModel
    {
        return DB::transaction(function () use ($model): JournalEntryModel {
            // Serialise concurrent "post" clicks on the same draft.
            $locked = JournalEntryModel::query()->lockForUpdate()->findOrFail($model->id);
            $before = $locked->auditSnapshot();

            $result = $this->poster->postDraft($model->id);

            event(new JournalEntryPosted($this->context->id(), $result->entryId));

            $posted = $model->refresh();
            $this->audit->record(AuditEvent::Posted, $posted, $before, $posted->auditSnapshot());

            return $posted;
        });
    }
}
