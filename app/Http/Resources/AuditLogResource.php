<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects user eager-loaded.
 *
 * @property-read AuditLog $resource
 */
final class AuditLogResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'audit-logs';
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
        $log = $this->resource;
        $user = $log->user;

        return [
            'event' => $log->event->value,
            'auditable_type' => $log->auditable_type,
            'auditable_id' => $log->auditable_id,
            'before' => $log->before,
            'after' => $log->after,
            'user' => $user === null ? null : ['id' => $user->id, 'name' => $user->name],
            'created_at' => $log->created_at->toIso8601String(),
        ];
    }
}
