import type { RouteRecordRaw } from 'vue-router';

export const bankingRoutes: RouteRecordRaw[] = [
    { path: 'banking/reconciliation', name: 'banking.reconciliation', component: () => import('./ReconciliationView.vue') },
    { path: 'banking/rules', name: 'banking.rules', component: () => import('./BankRulesView.vue') },
];
