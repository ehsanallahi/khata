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
        await store.loadTaxSummary();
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
                <h1 class="text-lg font-semibold">{{ t('reports.tax_summary.title') }}</h1>
                <p v-if="store.taxSummary" class="text-sm text-slate-600">
                    {{ t('reports.between', { from: formatDate(store.taxSummary.from), to: formatDate(store.taxSummary.to) }) }}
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
                <button type="submit" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('common.apply') }}</button>
                <a :href="store.reportExportUrl('/reports/tax-summary', 'csv', { from: store.from || null, to: store.to || null })" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('common.export_csv') }}</a>
                <a :href="store.reportExportUrl('/reports/tax-summary', 'pdf', { from: store.from || null, to: store.to || null })" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('reports.export_pdf') }}</a>
            </form>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <div v-if="store.taxSummary" class="overflow-hidden rounded border border-slate-300 bg-white">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-slate-300 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <th class="px-3 py-2">{{ t('reports.tax_summary.tax_rate') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.tax_summary.rate') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.tax_summary.sales_net') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.tax_summary.collected_tax') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.tax_summary.purchases_net') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.tax_summary.paid_tax') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.tax_summary.net_tax') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="store.taxSummary.rows.length === 0">
                        <td colspan="7" class="px-3 py-6 text-center text-slate-500">{{ t('reports.empty') }}</td>
                    </tr>
                    <tr v-for="(row, idx) in store.taxSummary.rows" :key="row.tax_rate_id ?? `none-${idx}`" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-3 py-1.5 font-medium">{{ row.name }}</td>
                        <td class="px-3 py-1.5 text-right font-mono text-slate-600">{{ row.rate === null ? '—' : `${Number(row.rate)}%` }}</td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="row.sales_net" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="row.collected_tax" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="row.purchases_net" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="row.paid_tax" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono font-semibold"><MoneyText :value="row.net_tax" /></td>
                    </tr>
                    <tr class="border-t-2 border-slate-800 bg-slate-50 font-bold">
                        <td class="px-3 py-2" colspan="2">{{ t('reports.aged.total') }}</td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.taxSummary.totals.sales_net" /></td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.taxSummary.totals.collected_tax" /></td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.taxSummary.totals.purchases_net" /></td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.taxSummary.totals.paid_tax" /></td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.taxSummary.totals.net_tax" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
