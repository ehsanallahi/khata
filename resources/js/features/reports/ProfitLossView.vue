<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import MoneyText from '@/ui/MoneyText.vue';
import { useReportsStore } from './store';

const store = useReportsStore();
const error = ref<unknown>(null);

async function load(): Promise<void> {
    error.value = null;
    try {
        await store.loadProfitLoss();
    } catch (caught) {
        error.value = caught;
    }
}

onMounted(load);
</script>

<template>
    <section class="max-w-5xl space-y-3">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-lg font-semibold">{{ t('reports.profit_loss.title') }}</h1>
                <p v-if="store.profitLoss" class="text-sm text-slate-600">
                    {{ t('reports.between', { from: formatDate(store.profitLoss.from), to: formatDate(store.profitLoss.to) }) }}
                </p>
            </div>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="load">
                <label class="flex flex-col text-xs">
                    <span class="text-slate-600">{{ t('common.from') }}</span>
                    <input v-model="store.from" type="date" class="rounded border border-slate-300 px-2 py-1 text-sm">
                </label>
                <label class="flex flex-col text-xs">
                    <span class="text-slate-600">{{ t('common.to') }}</span>
                    <input v-model="store.to" type="date" class="rounded border border-slate-300 px-2 py-1 text-sm">
                </label>
                <label class="flex flex-col text-xs">
                    <span class="text-slate-600">{{ t('reports.compare') }}</span>
                    <select v-model="store.compare" class="rounded border border-slate-300 bg-white px-2 py-1 text-sm" @change="load">
                        <option value="">{{ t('reports.compare_none') }}</option>
                        <option value="previous">{{ t('reports.compare_previous') }}</option>
                        <option value="prior_year">{{ t('reports.compare_prior_year') }}</option>
                    </select>
                </label>
                <button type="submit" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('common.apply') }}</button>
                <a :href="store.reportExportUrl('/reports/profit-loss', 'csv', { from: store.from || null, to: store.to || null, compare: store.compare || null })" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('common.export_csv') }}</a>
                <a :href="store.reportExportUrl('/reports/profit-loss', 'pdf', { from: store.from || null, to: store.to || null, compare: store.compare || null })" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('reports.export_pdf') }}</a>
            </form>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <div v-if="store.profitLoss" class="overflow-hidden rounded border border-slate-300 bg-white">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-slate-300 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <th class="px-3 py-2">{{ t('reports.account') }}</th>
                        <th class="px-3 py-2 text-right">{{ formatDate(store.profitLoss.from) }} – {{ formatDate(store.profitLoss.to) }}</th>
                        <th v-if="store.profitLoss.compare_from" class="px-3 py-2 text-right">
                            {{ formatDate(store.profitLoss.compare_from) }} – {{ formatDate(store.profitLoss.compare_to ?? '') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="bg-slate-100 text-xs font-semibold uppercase text-slate-700">
                        <td :colspan="store.profitLoss.compare_from ? 3 : 2" class="px-3 py-1.5">{{ t('reports.profit_loss.income') }}</td>
                    </tr>
                    <tr v-for="row in store.profitLoss.income" :key="row.account_id" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-3 py-1.5">
                            <RouterLink :to="{ name: 'reports.general-ledger', query: { account_id: row.account_id, from: store.profitLoss.from, to: store.profitLoss.to } }" class="text-blue-700 hover:underline">
                                {{ row.code }} · {{ row.name }}
                            </RouterLink>
                        </td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="row.amount" /></td>
                        <td v-if="store.profitLoss.compare_from" class="px-3 py-1.5 text-right font-mono text-slate-600">
                            <MoneyText v-if="row.compare" :value="row.compare" />
                        </td>
                    </tr>
                    <tr class="border-b border-slate-300 bg-slate-50 font-semibold">
                        <td class="px-3 py-2">{{ t('reports.profit_loss.total_income') }}</td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.profitLoss.total_income" /></td>
                        <td v-if="store.profitLoss.compare_from" class="px-3 py-2 text-right font-mono text-slate-600">
                            <MoneyText v-if="store.profitLoss.compare_total_income" :value="store.profitLoss.compare_total_income" />
                        </td>
                    </tr>

                    <tr class="bg-slate-100 text-xs font-semibold uppercase text-slate-700">
                        <td :colspan="store.profitLoss.compare_from ? 3 : 2" class="px-3 py-1.5">{{ t('reports.profit_loss.expenses') }}</td>
                    </tr>
                    <tr v-for="row in store.profitLoss.expenses" :key="row.account_id" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-3 py-1.5">
                            <RouterLink :to="{ name: 'reports.general-ledger', query: { account_id: row.account_id, from: store.profitLoss.from, to: store.profitLoss.to } }" class="text-blue-700 hover:underline">
                                {{ row.code }} · {{ row.name }}
                            </RouterLink>
                        </td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="row.amount" /></td>
                        <td v-if="store.profitLoss.compare_from" class="px-3 py-1.5 text-right font-mono text-slate-600">
                            <MoneyText v-if="row.compare" :value="row.compare" />
                        </td>
                    </tr>
                    <tr class="border-b border-slate-300 bg-slate-50 font-semibold">
                        <td class="px-3 py-2">{{ t('reports.profit_loss.total_expenses') }}</td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.profitLoss.total_expenses" /></td>
                        <td v-if="store.profitLoss.compare_from" class="px-3 py-2 text-right font-mono text-slate-600">
                            <MoneyText v-if="store.profitLoss.compare_total_expenses" :value="store.profitLoss.compare_total_expenses" />
                        </td>
                    </tr>

                    <tr class="border-t-2 border-slate-800 bg-slate-50 font-bold">
                        <td class="px-3 py-2.5">{{ t('reports.profit_loss.net_profit') }}</td>
                        <td class="px-3 py-2.5 text-right font-mono"><MoneyText :value="store.profitLoss.net_profit" /></td>
                        <td v-if="store.profitLoss.compare_from" class="px-3 py-2.5 text-right font-mono text-slate-600">
                            <MoneyText v-if="store.profitLoss.compare_net_profit" :value="store.profitLoss.compare_net_profit" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
