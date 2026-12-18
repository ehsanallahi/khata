export type TenantRole = 'owner' | 'accountant' | 'viewer';

export interface TenantSummary {
    id: number;
    name: string;
    slug: string;
    base_currency: string;
    timezone: string;
    role: TenantRole;
}

export interface SessionUser {
    id: string;
    name: string;
    email: string;
    active_tenant_id: number | null;
    tenants: TenantSummary[];
}

/** JSON:API document returned by login, me and tenant switch. */
export interface SessionDocument {
    data: {
        type: 'users';
        id: string;
        attributes: Omit<SessionUser, 'id'>;
    };
}
