<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\AuditEvent;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An append-only record of a change (FR-8.5). A database trigger refuses
 * UPDATE, DELETE and TRUNCATE; there is no route that changes one.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $user_id
 * @property AuditEvent $event
 * @property string $auditable_type
 * @property int $auditable_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property CarbonImmutable $created_at
 */
final class AuditLog extends Model
{
    use BelongsToTenant;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['user_id', 'event', 'auditable_type', 'auditable_id', 'before', 'after'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'event' => AuditEvent::class,
            'auditable_id' => 'integer',
            'before' => 'array',
            'after' => 'array',
        ];
    }
}
