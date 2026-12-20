import type { RouteRecordRaw } from 'vue-router';

export const authRoutes: RouteRecordRaw[] = [
    {
        path: '/login',
        name: 'login',
        component: () => import('./LoginView.vue'),
        meta: { guest: true },
    },
];

/** Inside the app shell. Reachable with no active tenant: it is the user's own. */
export const accountRoutes: RouteRecordRaw[] = [
    {
        path: 'account/password',
        name: 'account-password',
        component: () => import('./ChangePasswordView.vue'),
        meta: { tenantless: true },
    },
];
