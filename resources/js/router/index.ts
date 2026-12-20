import type { Pinia } from 'pinia';
import { createRouter, createWebHistory, type Router } from 'vue-router';
import { accountsRoutes } from '@/features/accounts/routes';
import { accountRoutes, authRoutes } from '@/features/auth/routes';
import { useSessionStore } from '@/features/auth/store';
import { bankingRoutes } from '@/features/banking/routes';
import { dashboardRoutes } from '@/features/dashboard/routes';
import { journalRoutes } from '@/features/journal/routes';
import { paymentsRoutes } from '@/features/payments/routes';
import { purchasesRoutes } from '@/features/purchases/routes';
import { reportsRoutes } from '@/features/reports/routes';
import { salesRoutes } from '@/features/sales/routes';
import { settingsRoutes } from '@/features/settings/routes';

declare module 'vue-router' {
    interface RouteMeta {
        /** Only reachable when signed out (e.g. login). */
        guest?: boolean;
        /** Shown even when the user has no active tenant (e.g. their own password). */
        tenantless?: boolean;
    }
}

export function createAppRouter(pinia: Pinia): Router {
    const router = createRouter({
        history: createWebHistory(),
        routes: [
            ...authRoutes,
            {
                path: '/',
                component: () => import('@/layouts/AppShell.vue'),
                children: [
                    ...dashboardRoutes,
                    ...journalRoutes, ...accountsRoutes,
                    ...salesRoutes,
                    ...purchasesRoutes,
                    ...paymentsRoutes,
                    ...bankingRoutes,
                    ...reportsRoutes,
                    ...settingsRoutes,
                    ...accountRoutes,
                ],
            },
            { path: '/:pathMatch(.*)*', redirect: '/' },
        ],
    });

    router.beforeEach(async (to) => {
        const session = useSessionStore(pinia);

        if (!session.loaded) {
            await session.load();
        }

        if (to.meta.guest === true) {
            return session.isAuthenticated ? { name: 'dashboard' } : true;
        }

        return session.isAuthenticated ? true : { name: 'login', query: { redirect: to.fullPath } };
    });

    return router;
}
