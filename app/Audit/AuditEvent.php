<?php

declare(strict_types=1);

namespace App\Audit;

/**
 * What happened to an audited record (FR-8.5). Stored as the value; the SPA
 * translates it, so adding a case means adding an `audit.event.*` string.
 */
enum AuditEvent: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Posted = 'posted';
    case Reversed = 'reversed';
    case Archived = 'archived';
    case Restored = 'restored';
    case Closed = 'closed';
    case Reopened = 'reopened';
    case Locked = 'locked';
    case Issued = 'issued';
    case Approved = 'approved';
    case Voided = 'voided';
    case Sent = 'sent';
    case Allocated = 'allocated';
}
