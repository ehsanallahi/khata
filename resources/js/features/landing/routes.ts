import type { RouteRecordRaw } from 'vue-router';

export const landingRoutes: RouteRecordRaw[] = [
    {
        path: '/welcome',
        name: 'landing',
        component: () => import('./LandingView.vue'),
        meta: { public: true },
    },
];
