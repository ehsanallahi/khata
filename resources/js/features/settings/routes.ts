import type { RouteRecordRaw } from 'vue-router';

export const settingsRoutes: RouteRecordRaw[] = [
    {
        path: 'settings/periods',
        name: 'periods',
        component: () => import('./PeriodsView.vue'),
    },
    {
        path: 'settings/tax-rates',
        name: 'tax-rates',
        component: () => import('./TaxRatesView.vue'),
    },
    {
        path: 'settings/bank-accounts',
        name: 'bank-accounts',
        component: () => import('./BankAccountsView.vue'),
    },
    {
        path: 'settings/exchange-rates',
        name: 'exchange-rates',
        component: () => import('./ExchangeRatesView.vue'),
    },
];
