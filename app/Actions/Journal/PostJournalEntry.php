<?php

declare(strict_types=1);

namespace App\Actions\Journal;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Ledger\Events\JournalEntryPosted;
use App\Models\JournalEntry as JournalEntryModel;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Posting\Poster;

/**
 * The posting path every module uses: one transaction that stores the entry
 * and its lines, checks the invariants, marks it posted and updates the
 * balance cache. Nothing partial survives a failure (SRS §3 "Posting").
 */
final readonly class PostJournalEntry
{
    public function __construct(
        private Poster $poster,
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    public function execute(JournalEntry $entry): JournalEntryModel
    {
        return DB::transaction(function () use ($entry): JournalEntryModel {
            $result = $this->poster->post($entry);

            event(new JournalEntryPosted($this->context->id(), $result->entryId));

            $posted = JournalEntryModel::query()->findOrFail($result->entryId);
            $this->audit->record(AuditEvent::Posted, $posted, null, $posted->auditSnapshot());

            return $posted;
        });
    }
}
