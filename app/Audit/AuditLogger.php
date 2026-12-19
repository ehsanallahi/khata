<?php

declare(strict_types=1);

namespace App\Audit;

use App\Models\AuditLog;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Writes audit rows (FR-8.5). Actions call it inside their own transaction,
 * so an audit row exists exactly when the change it describes was committed.
 * The actor is the authenticated user, or null for console and queued work.
 */
final readonly class AuditLogger
{
    public function __construct(
        private AuthFactory $auth,
        private TenantContext $context,
    ) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(AuditEvent $event, Auditable&Model $subject, ?array $before, ?array $after): void
    {
        AuditLog::query()->create([
            'user_id' => $this->actorId(),
            'event' => $event,
            'auditable_type' => $subject->auditType(),
            'auditable_id' => $subject->getKey(),
            'before' => $before,
            'after' => $after,
        ]);
    }

    /**
     * One "created" row per record, in a single insert.
     *
     * @param  iterable<Auditable&Model>  $subjects
     */
    public function recordCreatedMany(iterable $subjects): void
    {
        $now = Date::now();
        $rows = [];

        foreach ($subjects as $subject) {
            $rows[] = [
                // A bulk insert fires no model events, so tenant_id is set here.
                'tenant_id' => $this->context->id(),
                'user_id' => $this->actorId(),
                'event' => AuditEvent::Created->value,
                'auditable_type' => $subject->auditType(),
                'auditable_id' => $subject->getKey(),
                'before' => null,
                'after' => json_encode($subject->auditSnapshot(), JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table((new AuditLog)->getTable())->insert($rows);
        }
    }

    private function actorId(): ?int
    {
        $id = $this->auth->guard()->id();

        return is_int($id) ? $id : null;
    }
}
