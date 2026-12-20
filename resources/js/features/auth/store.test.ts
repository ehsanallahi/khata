import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/lib/api';
import { sessionApi } from './api';
import { useSessionStore } from './store';
import type { SessionUser } from './types';

const user: SessionUser = {
    id: '1',
    name: 'Ada',
    email: 'ada@example.test',
    active_tenant_id: 20,
    tenants: [
        { id: 10, name: 'Acme', slug: 'acme', base_currency: 'USD', timezone: 'UTC', role: 'owner' },
        { id: 20, name: 'Zed', slug: 'zed', base_currency: 'PKR', timezone: 'Asia/Karachi', role: 'viewer' },
    ],
};

describe('session store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
    });

    it('derives the active tenant from the server-chosen id', async () => {
        vi.spyOn(sessionApi, 'me').mockResolvedValue(user);
        const session = useSessionStore();

        await session.load();

        expect(session.isAuthenticated).toBe(true);
        expect(session.activeTenant?.name).toBe('Zed');
    });

    it('treats 401 on load as signed out, not as an error', async () => {
        vi.spyOn(sessionApi, 'me').mockRejectedValue(new ApiError(401, 'Unauthenticated.'));
        const session = useSessionStore();

        await session.load();

        expect(session.loaded).toBe(true);
        expect(session.isAuthenticated).toBe(false);
    });

    it('rethrows other errors on load but still marks it loaded', async () => {
        vi.spyOn(sessionApi, 'me').mockRejectedValue(new ApiError(500, 'Server Error'));
        const session = useSessionStore();

        await expect(session.load()).rejects.toBeInstanceOf(ApiError);
        expect(session.loaded).toBe(true);
    });

    it('has no active tenant when the user belongs to none', async () => {
        vi.spyOn(sessionApi, 'me').mockResolvedValue({ ...user, active_tenant_id: null, tenants: [] });
        const session = useSessionStore();

        await session.load();

        expect(session.activeTenant).toBeNull();
    });

    it('replaces the user with the server response after switching tenant', async () => {
        vi.spyOn(sessionApi, 'switchTenant').mockResolvedValue({ ...user, active_tenant_id: 10 });
        const session = useSessionStore();

        await session.switchTenant(10);

        expect(sessionApi.switchTenant).toHaveBeenCalledWith(10);
        expect(session.activeTenant?.name).toBe('Acme');
    });

    it('clears the user on logout', async () => {
        vi.spyOn(sessionApi, 'login').mockResolvedValue(user);
        vi.spyOn(sessionApi, 'logout').mockResolvedValue(undefined);
        const session = useSessionStore();

        await session.login('ada@example.test', 'password');
        await session.logout();

        expect(session.user).toBeNull();
    });
    it('changes the password without touching the signed-in user', async () => {
        vi.spyOn(sessionApi, 'me').mockResolvedValue(user);
        const change = vi.spyOn(sessionApi, 'changePassword').mockResolvedValue();
        const session = useSessionStore();
        await session.load();

        await session.changePassword('old-secret', 'a-new-long-secret', 'a-new-long-secret');

        expect(change).toHaveBeenCalledWith('old-secret', 'a-new-long-secret', 'a-new-long-secret');
        expect(session.user?.email).toBe('ada@example.test');
    });
});
