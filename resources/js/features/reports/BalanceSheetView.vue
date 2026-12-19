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
        await store.loadBalanceSheet();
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
                <h1 class="text-lg font-semibold">{{ t('reports.balance_sheet.title') }}</h1>
                <p v-if="store.balanceSheet" class="text-sm text-slate-600">
                    {{ t('reports.as_at', { date: formatDate(store.balanceSheet.as_of) }) }}
                </p>
            </div>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="load">
                <label class="flex flex-col text-xs">
                    <span class="text-slate-600">{{ t('reports.as_of') }}</span>
                    <input v-model="store.asOf" type="date" class="rounded border border-slate-300 px-2 py-1 text-sm">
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
                <a :href="store.reportExportUrl('/reports/balance-sheet', 'csv', { as_of: store.asOf || null, compare: store.compare || null })" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('common.export_csv') }}</a>
                <a :href="store.reportExportUrl('/reports/balance-sheet', 'pdf', { as_of: store.asOf || null, compare: store.compare || null })" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('reports.export_pdf') }}</a>
            </form>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <div v-if="store.balanceSheet" class="overflow-hidden rounded border border-slate-300 bg-white">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-slate-300 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <th class="px-3 py-2">{{ t('reports.account') }}</th>
                        <th class="px-3 py-2 text-right">{{ formatDate(store.balanceSheet.as_of) }}</th>
                        <th v-if="store.balanceSheet.compare_as_of" class="px-3 py-2 text-right">{{ formatDate(store.balanceSheet.compare_as_of) }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="bg-slate-100 text-xs font-semibold uppercase text-slate-700">
                        <td :colspan="store.balanceSheet.compare_as_of ? 3 : 2" class="px-3 py-1.5">{{ t('reports.balance_sheet.assets') }}</td>
                    </tr>
                    <tr v-for="row in store.balanceSheet.assets" :key="row.account_id" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-3 py-1.5">
                            <RouterLink :to="{ name: 'reports.general-ledger', query: { account_id: row.account_id, to: store.balanceSheet.as_of } }" class="text-blue-700 hover:underline">
                                {{ row.code }} · {{ row.name }}
                            </RouterLink>
                        </td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="row.amount" /></td>
                        <td v-if="store.balanceSheet.compare_as_of" class="px-3 py-1.5 text-right font-mono text-slate-600">
                            <MoneyText v-if="row.compare" :value="row.compare" />
                        </td>
                    </tr>
                    <tr class="border-b border-slate-300 bg-slate-50 font-semibold">
                        <td class="px-3 py-2">{{ t('reports.balance_sheet.total_assets') }}</td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.balanceSheet.total_assets" /></td>
                        <td v-if="store.balanceSheet.compare_as_of" class="px-3 py-2 text-right font-mono text-slate-600">
                            <MoneyText v-if="store.balanceSheet.compare_total_assets" :value="store.balanceSheet.compare_total_assets" />
                        </td>
                    </tr>

                    <tr class="bg-slate-100 text-xs font-semibold uppercase text-slate-700">
                        <td :colspan="store.balanceSheet.compare_as_of ? 3 : 2" class="px-3 py-1.5">{{ t('reports.balance_sheet.liabilities') }}</td>
                    </tr>
                    <tr v-for="row in store.balanceSheet.liabilities" :key="row.account_id" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-3 py-1.5">
                            <RouterLink :to="{ name: 'reports.general-ledger', query: { account_id: row.account_id, to: store.balanceSheet.as_of } }" class="text-blue-700 hover:underline">
                                {{ row.code }} · {{ row.name }}
                            </RouterLink>
                        </td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="row.amount" /></td>
                        <td v-if="store.balanceSheet.compare_as_of" class="px-3 py-1.5 text-right font-mono text-slate-600">
                            <MoneyText v-if="row.compare" :value="row.compare" />
                        </td>
                    </tr>
                    <tr class="border-b border-slate-300 bg-slate-50 font-semibold">
                        <td class="px-3 py-2">{{ t('reports.balance_sheet.total_liabilities') }}</td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.balanceSheet.total_liabilities" /></td>
                        <td v-if="store.balanceSheet.compare_as_of" class="px-3 py-2 text-right font-mono text-slate-600">
                            <MoneyText v-if="store.balanceSheet.compare_total_liabilities" :value="store.balanceSheet.compare_total_liabilities" />
                        </td>
                    </tr>

                    <tr class="bg-slate-100 text-xs font-semibold uppercase text-slate-700">
                        <td :colspan="store.balanceSheet.compare_as_of ? 3 : 2" class="px-3 py-1.5">{{ t('reports.balance_sheet.equity') }}</td>
                    </tr>
                    <tr v-for="row in store.balanceSheet.equity" :key="row.account_id" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-3 py-1.5">
                            <RouterLink :to="{ name: 'reports.general-ledger', query: { account_id: row.account_id, to: store.balanceSheet.as_of } }" class="text-blue-700 hover:underline">
                                {{ row.code }} · {{ row.name }}
                            </RouterLink>
                        </td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="row.amount" /></td>
                        <td v-if="store.balanceSheet.compare_as_of" class="px-3 py-1.5 text-right font-mono text-slate-600">
                            <MoneyText v-if="row.compare" :value="row.compare" />
                        </td>
                    </tr>
                    <tr class="border-b border-slate-100">
                        <td class="px-3 py-1.5">{{ t('reports.balance_sheet.current_earnings') }}</td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="store.balanceSheet.current_earnings" /></td>
                        <td v-if="store.balanceSheet.compare_as_of" class="px-3 py-1.5 text-right font-mono text-slate-600">
                            <MoneyText v-if="store.balanceSheet.compare_current_earnings" :value="store.balanceSheet.compare_current_earnings" />
                        </td>
                    </tr>
                    <tr class="border-b border-slate-300 bg-slate-50 font-semibold">
                        <td class="px-3 py-2">{{ t('reports.balance_sheet.total_equity') }}</td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.balanceSheet.total_equity" /></td>
                        <td v-if="store.balanceSheet.compare_as_of" class="px-3 py-2 text-right font-mono text-slate-600">
                            <MoneyText v-if="store.balanceSheet.compare_total_equity" :value="store.balanceSheet.compare_total_equity" />
                        </td>
                    </tr>

                    <tr class="border-t-2 border-slate-800 bg-slate-50 font-bold">
                        <td class="px-3 py-2.5">{{ t('reports.balance_sheet.total_liabilities_equity') }}</td>
                        <td class="px-3 py-2.5 text-right font-mono"><MoneyText :value="store.balanceSheet.total_liabilities_and_equity" /></td>
                        <td v-if="store.balanceSheet.compare_as_of" class="px-3 py-2.5 text-right font-mono text-slate-600">
                            <MoneyText v-if="store.balanceSheet.compare_total_liabilities_and_equity" :value="store.balanceSheet.compare_total_liabilities_and_equity" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
