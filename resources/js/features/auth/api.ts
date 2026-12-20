import { api } from '@/lib/api';
import type { SessionDocument, SessionUser } from './types';

function unwrap(document: SessionDocument): SessionUser {
    return { id: document.data.id, ...document.data.attributes };
}

export const sessionApi = {
    me: async (): Promise<SessionUser> => unwrap(await api.get<SessionDocument>('/auth/me')),

    login: async (email: string, password: string, remember: boolean): Promise<SessionUser> =>
        unwrap(await api.post<SessionDocument>('/auth/login', { email, password, remember })),

    logout: async (): Promise<void> => {
        await api.post<undefined>('/auth/logout');
    },

    changePassword: async (currentPassword: string, password: string, passwordConfirmation: string): Promise<void> => {
        await api.post<undefined>('/auth/password', {
            current_password: currentPassword,
            password,
            password_confirmation: passwordConfirmation,
        });
    },

    switchTenant: async (tenantId: number): Promise<SessionUser> =>
        unwrap(await api.post<SessionDocument>('/auth/tenant', { tenant_id: tenantId })),
};
