import type { RouteRecordRaw } from 'vue-router';

export const paymentsRoutes: RouteRecordRaw[] = [
    { path: 'payments', name: 'payments', component: () => import('./PaymentsView.vue') },
    { path: 'payments/:id(\\d+)', name: 'payment', component: () => import('./PaymentView.vue'), props: (route) => ({ id: Number(route.params.id) }) },
];
