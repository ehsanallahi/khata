<?php

declare(strict_types=1);

namespace App\Actions\Records;

use App\Audit\Auditable;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Create or update a reference record (customer, vendor, tax rate, bank
 * account) and audit it. The type's own rules run in $check, against the
 * locked row with the changes filled but not saved.
 */
final readonly class SaveRecord
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @template T of Model&Auditable
     *
     * @param  T  $record  a new instance to create, or an existing one to update
     * @param  array<string, mixed>  $attributes
     * @param  (Closure(T): void)|null  $check
     * @return T
     */
    public function execute(Model&Auditable $record, array $attributes, ?Closure $check = null): Model&Auditable
    {
        return DB::transaction(function () use ($record, $attributes, $check): Model&Auditable {
            $creating = ! $record->exists;

            if (! $creating) {
                /** @var T $record */
                $record = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            }

            $before = $creating ? null : $record->auditSnapshot();
            $record->fill($attributes);

            if (! $creating && ! $record->isDirty()) {
                return $record;
            }

            if ($check !== null) {
                $check($record);
            }

            $archiving = ! $creating && $record->isDirty('is_archived');
            $record->save();
            // Read back database defaults and normalised values (numeric scale).
            $record->refresh();

            $event = match (true) {
                $creating => AuditEvent::Created,
                $archiving && (bool) $record->getAttribute('is_archived') => AuditEvent::Archived,
                $archiving => AuditEvent::Restored,
                default => AuditEvent::Updated,
            };
            $this->audit->record($event, $record, $before, $record->auditSnapshot());

            return $record;
        });
    }
}
