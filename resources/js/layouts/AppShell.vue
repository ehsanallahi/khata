<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router';
import TenantSwitcher from '@/features/auth/TenantSwitcher.vue';
import { useSessionStore } from '@/features/auth/store';
import { t, type MessageKey } from '@/i18n';

/**
 * Persistent left navigation, tenant switcher in the header, content area
 * (SRS §8 Structure). Feature areas add their nav entries as they land.
 */
const session = useSessionStore();
const router = useRouter();
const route = useRoute();

interface NavItem {
    to: string;
    label: MessageKey;
    exact?: boolean;
}

const navigation: { heading: MessageKey | null; items: NavItem[] }[] = [
    { heading: null, items: [{ to: '/', label: 'nav.dashboard', exact: true }] },
    {
        heading: 'nav.sales',
        items: [
            { to: '/sales/invoices', label: 'nav.invoices' },
            { to: '/sales/credit-notes', label: 'nav.credit_notes' },
            { to: '/sales/customers', label: 'nav.customers' },
        ],
    },
    {
        heading: 'nav.purchases',
        items: [
            { to: '/purchases/bills', label: 'nav.bills' },
            { to: '/purchases/expenses', label: 'nav.expenses' },
            { to: '/purchases/vendors', label: 'nav.vendors' },
        ],
    },
    {
        heading: 'nav.banking',
        items: [
            { to: '/banking/reconciliation', label: 'nav.reconciliation' },
            { to: '/banking/rules', label: 'nav.bank_rules' },
            { to: '/payments', label: 'nav.payments' },
        ],
    },
    {
        heading: 'nav.accounting',
        items: [
            { to: '/journal', label: 'nav.journal' },
            { to: '/accounts', label: 'nav.accounts' },
        ],
    },
    {
        heading: 'nav.reports',
        items: [
            { to: '/reports/trial-balance', label: 'nav.trial_balance' },
            { to: '/reports/profit-loss', label: 'nav.profit_loss' },
            { to: '/reports/balance-sheet', label: 'nav.balance_sheet' },
            { to: '/reports/general-ledger', label: 'nav.general_ledger' },
            { to: '/reports/aged-receivables', label: 'nav.aged_receivables' },
            { to: '/reports/aged-payables', label: 'nav.aged_payables' },
            { to: '/reports/tax-summary', label: 'nav.tax_summary' },
        ],
    },
    {
        heading: 'nav.settings',
        items: [
            { to: '/settings/periods', label: 'nav.periods' },
            { to: '/settings/tax-rates', label: 'nav.tax_rates' },
            { to: '/settings/bank-accounts', label: 'nav.bank_accounts' },
            { to: '/settings/exchange-rates', label: 'nav.exchange_rates' },
        ],
    },
];

async function logout(): Promise<void> {
    await session.logout();
    await router.replace({ name: 'login' });
}
</script>

<template>
    <div class="flex h-screen flex-col bg-slate-50 text-slate-900">
        <header class="flex h-11 shrink-0 items-center justify-between gap-4 bg-slate-900 px-4 text-white">
            <span class="font-semibold">{{ t('app.name') }}</span>
            <div class="flex items-center gap-4">
                <TenantSwitcher />
                <RouterLink
                    :to="{ name: 'account-password' }"
                    class="rounded px-2 py-1 text-slate-300 hover:bg-slate-700 hover:text-white"
                    :title="t('account.password.link_title')"
                >
                    {{ session.user?.name }}
                </RouterLink>
                <button type="button" class="rounded px-2 py-1 hover:bg-slate-700" @click="logout">
                    {{ t('auth.logout') }}
                </button>
            </div>
        </header>

        <div class="flex min-h-0 flex-1">
            <nav :aria-label="t('shell.navigation')" class="w-48 shrink-0 overflow-y-auto border-r border-slate-300 bg-white py-2">
                <div v-for="group in navigation" :key="group.heading ?? 'home'" class="mb-2">
                    <h2 v-if="group.heading !== null" class="px-4 pb-0.5 pt-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ t(group.heading) }}</h2>
                    <RouterLink
                        v-for="item in group.items"
                        :key="item.to"
                        :to="item.to"
                        class="block px-4 py-1.5 hover:bg-slate-100"
                        :active-class="item.exact ? '' : 'bg-blue-50 font-medium text-blue-800'"
                        :exact-active-class="item.exact ? 'bg-blue-50 font-medium text-blue-800' : ''"
                    >
                        {{ t(item.label) }}
                    </RouterLink>
                </div>
            </nav>

            <main class="min-w-0 flex-1 overflow-auto p-4">
                <p v-if="session.activeTenant === null && route.meta.tenantless !== true" role="status" class="rounded border border-amber-300 bg-amber-50 px-3 py-2">
                    {{ t('shell.no_tenant') }}
                </p>
                <RouterView v-else />
            </main>
        </div>
    </div>
</template>
