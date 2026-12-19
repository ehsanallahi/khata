<?php

declare(strict_types=1);

namespace App\Actions\Records;

use App\Audit\Auditable;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Exceptions\DomainRuleViolation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Delete a reference record nothing points at. Whether anything does is the
 * database's answer: every reference is a restricting foreign key, so a
 * record in use fails with SQLSTATE 23503 and $inUse is thrown instead.
 */
final readonly class DeleteRecord
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(Model&Auditable $record, DomainRuleViolation $inUse): void
    {
        try {
            DB::transaction(function () use ($record): void {
                $locked = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
                $this->audit->record(AuditEvent::Deleted, $locked, $locked->auditSnapshot(), null);
                $locked->delete();
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23503') {
                throw $inUse;
            }

            throw $e;
        }
    }
}
