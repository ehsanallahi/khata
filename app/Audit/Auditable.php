<?php

declare(strict_types=1);

namespace App\Audit;

/**
 * A model whose changes are written to the audit log.
 */
interface Auditable
{
    /**
     * The record's API resource type, e.g. "journal-entries". Stored instead
     * of the class name so the log survives refactors and can be exposed.
     */
    public function auditType(): string;

    /**
     * The state worth keeping, as plain JSON-safe values. Taken before and
     * after a change.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array;
}
