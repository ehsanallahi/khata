import type { RouteRecordRaw } from 'vue-router';

export const accountsRoutes: RouteRecordRaw[] = [
    {
        path: 'accounts',
        name: 'accounts',
        component: () => import('./AccountsView.vue'),
    },
    {
        path: 'accounts/:id(\\d+)/ledger',
        name: 'account-ledger',
        component: () => import('./AccountLedgerView.vue'),
        props: (route) => ({ id: Number(route.params.id) }),
    },
];
