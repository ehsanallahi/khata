<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\Document;
use App\Exceptions\DocumentNotDraft;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Delete a draft invoice, credit note or bill. A posted document is voided
 * instead; the database refuses to delete one either way.
 */
final readonly class DeleteDraftDocument
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Model&Document $document): void
    {
        DB::transaction(function () use ($document): void {
            /** @var Model&Document $locked */
            $locked = $document->newQuery()->lockForUpdate()->findOrFail($document->getKey());

            if (! $locked->isDraft()) {
                throw new DocumentNotDraft;
            }

            $this->audit->record(AuditEvent::Deleted, $locked, $locked->auditSnapshot(), null);

            $locked->lines()->delete();
            $locked->delete();
        });
    }
}
