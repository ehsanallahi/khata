import type { RouteRecordRaw } from 'vue-router';

export const reportsRoutes: RouteRecordRaw[] = [
    { path: 'reports/trial-balance', name: 'trial-balance', component: () => import('./TrialBalanceView.vue') },
    { path: 'reports/profit-loss', name: 'reports.profit-loss', component: () => import('./ProfitLossView.vue') },
    { path: 'reports/balance-sheet', name: 'reports.balance-sheet', component: () => import('./BalanceSheetView.vue') },
    { path: 'reports/general-ledger', name: 'reports.general-ledger', component: () => import('./GeneralLedgerView.vue') },
    { path: 'reports/aged-receivables', name: 'reports.aged-receivables', component: () => import('./AgedReportView.vue'), props: { kind: 'receivables' } },
    { path: 'reports/aged-payables', name: 'reports.aged-payables', component: () => import('./AgedReportView.vue'), props: { kind: 'payables' } },
    { path: 'reports/tax-summary', name: 'reports.tax-summary', component: () => import('./TaxSummaryView.vue') },
];
