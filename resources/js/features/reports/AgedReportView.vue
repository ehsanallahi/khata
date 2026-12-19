<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import MoneyText from '@/ui/MoneyText.vue';
import { useReportsStore } from './store';

const props = defineProps<{
    kind: 'receivables' | 'payables';
}>();

const store = useReportsStore();
const error = ref<unknown>(null);

async function load(): Promise<void> {
    error.value = null;
    try {
        await store.loadAged(props.kind);
    } catch (caught) {
        error.value = caught;
    }
}

onMounted(load);
watch(() => props.kind, load);
</script>

<template>
    <section class="max-w-5xl space-y-3">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-lg font-semibold">
                    {{ kind === 'receivables' ? t('reports.aged_receivables.title') : t('reports.aged_payables.title') }}
                </h1>
                <p v-if="store.agedReport" class="text-sm text-slate-600">
                    {{ t('reports.as_at', { date: formatDate(store.agedReport.as_of) }) }}
                </p>
            </div>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="load">
                <label class="flex flex-col text-xs">
                    <span class="text-slate-600">{{ t('reports.as_of') }}</span>
                    <input v-model="store.asOf" type="date" class="rounded border border-slate-300 px-2 py-1 text-sm">
                </label>
                <button type="submit" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('common.apply') }}</button>
                <a
                    :href="store.reportExportUrl(kind === 'receivables' ? '/reports/aged-receivables' : '/reports/aged-payables', 'csv', { as_of: store.asOf || null })"
                    class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100"
                >
                    {{ t('common.export_csv') }}
                </a>
                <a
                    :href="store.reportExportUrl(kind === 'receivables' ? '/reports/aged-receivables' : '/reports/aged-payables', 'pdf', { as_of: store.asOf || null })"
                    class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100"
                >
                    {{ t('reports.export_pdf') }}
                </a>
            </form>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <div v-if="store.agedReport" class="overflow-hidden rounded border border-slate-300 bg-white">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-slate-300 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <th class="px-3 py-2">{{ kind === 'receivables' ? t('reports.aged.customer') : t('reports.aged.vendor') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.aged.current') }}</th>
                        <th class="px-3 py-2 text-right">1–30</th>
                        <th class="px-3 py-2 text-right">31–60</th>
                        <th class="px-3 py-2 text-right">61–90</th>
                        <th class="px-3 py-2 text-right">90+</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.aged.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="store.agedReport.parties.length === 0">
                        <td colspan="7" class="px-3 py-6 text-center text-slate-500">{{ t('reports.empty') }}</td>
                    </tr>
                    <tr v-for="party in store.agedReport.parties" :key="party.party_id" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-3 py-1.5 font-medium">{{ party.name }}</td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="party.current" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="party.days_1_30" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="party.days_31_60" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="party.days_61_90" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="party.over_90" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono font-semibold"><MoneyText :value="party.total" /></td>
                    </tr>
                    <tr class="border-t-2 border-slate-800 bg-slate-50 font-bold">
                        <td class="px-3 py-2">{{ t('reports.aged.total') }}</td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.agedReport.totals.current" /></td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.agedReport.totals.days_1_30" /></td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.agedReport.totals.days_31_60" /></td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.agedReport.totals.days_61_90" /></td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.agedReport.totals.over_90" /></td>
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.agedReport.totals.total" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
