import type { RouteRecordRaw } from 'vue-router';

export const reportsRoutes: RouteRecordRaw[] = [
    {
        path: 'reports/trial-balance',
        name: 'trial-balance',
        component: () => import('./TrialBalanceView.vue'),
    },
];
