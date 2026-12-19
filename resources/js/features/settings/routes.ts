import type { RouteRecordRaw } from 'vue-router';

export const settingsRoutes: RouteRecordRaw[] = [
    {
        path: 'settings/periods',
        name: 'periods',
        component: () => import('./PeriodsView.vue'),
    },
];
