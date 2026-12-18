import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { ApiError } from '@/lib/api';
import { sessionApi } from './api';
import type { SessionUser, TenantSummary } from './types';

/**
 * The signed-in user and their active tenant. The server's session is the
 * source of truth; this store mirrors it and never picks a tenant itself.
 */
export const useSessionStore = defineStore('session', () => {
    const user = ref<SessionUser | null>(null);
    const loaded = ref(false);

    const isAuthenticated = computed(() => user.value !== null);

    const activeTenant = computed<TenantSummary | null>(() => {
        const current = user.value;
        if (current === null || current.active_tenant_id === null) {
            return null;
        }

        return current.tenants.find((tenant) => tenant.id === current.active_tenant_id) ?? null;
    });

    async function load(): Promise<void> {
        try {
            user.value = await sessionApi.me();
        } catch (error) {
            if (!(error instanceof ApiError && error.status === 401)) {
                throw error;
            }
            user.value = null;
        } finally {
            loaded.value = true;
        }
    }

    async function login(email: string, password: string, remember = false): Promise<void> {
        user.value = await sessionApi.login(email, password, remember);
        loaded.value = true;
    }

    async function logout(): Promise<void> {
        await sessionApi.logout();
        user.value = null;
    }

    async function switchTenant(tenantId: number): Promise<void> {
        user.value = await sessionApi.switchTenant(tenantId);
    }

    return { user, loaded, isAuthenticated, activeTenant, load, login, logout, switchTenant };
});
