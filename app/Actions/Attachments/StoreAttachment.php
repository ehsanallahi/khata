<?php

declare(strict_types=1);

namespace App\Actions\Attachments;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\Attachment;
use App\Models\Bill;
use App\Models\Expense;
use App\Support\Actor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * FR-4.3: store a receipt against a bill or expense, on the configured
 * private disk under a random name. The original name is kept only as
 * metadata. A receipt does not change the document, so posted documents
 * accept attachments too.
 */
final readonly class StoreAttachment
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Bill|Expense $document, UploadedFile $file): Attachment
    {
        $disk = (string) config('khata.attachments_disk');
        $extension = $file->guessExtension() ?? 'bin';
        $path = $file->storeAs(
            sprintf('attachments/%d/%s/%d', $document->tenant_id, $document->auditType(), $document->id),
            Str::uuid()->toString().'.'.$extension,
            $disk,
        );

        if ($path === false) {
            throw new \RuntimeException('The file could not be stored.');
        }

        try {
            return DB::transaction(function () use ($document, $file, $disk, $path): Attachment {
                $attachment = Attachment::query()->create([
                    'attachable_type' => $document->auditType(),
                    'attachable_id' => $document->id,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => (string) $file->getMimeType(),
                    'size_bytes' => (int) $file->getSize(),
                    'uploaded_by' => Actor::id(),
                ]);

                $this->audit->record(AuditEvent::Created, $attachment, null, $attachment->auditSnapshot());

                return $attachment;
            });
        } catch (Throwable $e) {
            // No row, no file.
            Storage::disk($disk)->delete($path);

            throw $e;
        }
    }
}
