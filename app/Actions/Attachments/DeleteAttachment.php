<?php

declare(strict_types=1);

namespace App\Actions\Attachments;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\Attachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Remove a receipt. The audit row keeps its name, type and size. The file
 * is deleted only after the row is gone, so a rollback never leaves a row
 * pointing at nothing.
 */
final readonly class DeleteAttachment
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Attachment $attachment): void
    {
        $file = DB::transaction(function () use ($attachment): array {
            $locked = Attachment::query()->lockForUpdate()->findOrFail($attachment->id);
            $this->audit->record(AuditEvent::Deleted, $locked, $locked->auditSnapshot(), null);
            $locked->delete();

            return [$locked->disk, $locked->path];
        });

        DB::afterCommit(fn () => Storage::disk($file[0])->delete($file[1]));
    }
}
