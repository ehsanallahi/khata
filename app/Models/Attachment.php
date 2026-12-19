<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A receipt or other file on a bill or expense (FR-4.3). Stored on a private
 * disk and served only through a signed, authorised route.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size_bytes
 * @property int|null $uploaded_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Attachment extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = ['attachable_type', 'attachable_id', 'disk', 'path', 'original_name', 'mime', 'size_bytes', 'uploaded_by'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function auditType(): string
    {
        return 'attachments';
    }

    public function auditSnapshot(): array
    {
        return [
            'attachable_type' => $this->attachable_type,
            'attachable_id' => $this->attachable_id,
            'original_name' => $this->original_name,
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
        ];
    }

    protected function casts(): array
    {
        return [
            'attachable_id' => 'integer',
            'size_bytes' => 'integer',
        ];
    }
}
