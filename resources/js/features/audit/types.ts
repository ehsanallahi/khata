import type { ResourceObject } from '@/lib/jsonapi';

export type AuditEvent =
    | 'created'
    | 'updated'
    | 'deleted'
    | 'posted'
    | 'reversed'
    | 'archived'
    | 'restored'
    | 'closed'
    | 'reopened'
    | 'locked';

export type AuditableType = 'journal-entries' | 'accounts' | 'periods' | 'fiscal-years';

export interface AuditLogAttributes {
    event: AuditEvent;
    auditable_type: AuditableType;
    auditable_id: number;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    user: { id: number; name: string } | null;
    created_at: string;
}

export type AuditLogResource = ResourceObject<'audit-logs', AuditLogAttributes>;
