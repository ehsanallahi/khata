<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Facades\URL;

/**
 * The download URL is signed and short-lived, and the route behind it still
 * requires the session and tenant (§6 "served through a signed, authorised
 * route").
 *
 * @property-read Attachment $resource
 */
final class AttachmentResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'attachments';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return self::present($this->resource);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(Attachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'attachable_type' => $attachment->attachable_type,
            'attachable_id' => $attachment->attachable_id,
            'original_name' => $attachment->original_name,
            'mime' => $attachment->mime,
            'size_bytes' => $attachment->size_bytes,
            'is_image' => $attachment->isImage(),
            'url' => URL::temporarySignedRoute('attachments.download', now()->addMinutes(10), ['attachment' => $attachment->id]),
            'created_at' => $attachment->created_at->toIso8601String(),
        ];
    }
}
