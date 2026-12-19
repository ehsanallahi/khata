<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import MoneyText from '@/ui/MoneyText.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { useReportsStore } from './store';

/**
 * FR-7.1 trial balance: every account with postings, its debit and credit
 * totals, and the net. The totals always agree, because every posted entry
 * balances; the footer says so rather than leaving it to the reader. Each
 * account opens its ledger.
 */
const store = useReportsStore();
const error = ref<unknown>(null);

async function load(): Promise<void> {
    error.value = null;
    try {
        await store.loadTrialBalance();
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
                <h1 class="text-lg font-semibold">{{ t('reports.trial_balance.title') }}</h1>
                <p v-if="store.trialBalance" class="text-slate-600">
                    {{
                        store.trialBalance.from === null
                            ? t('reports.as_at', { date: formatDate(store.trialBalance.to) })
                            : t('reports.between', { from: formatDate(store.trialBalance.from), to: formatDate(store.trialBalance.to) })
                    }}
                </p>
            </div>
            <form class="flex items-end gap-3" @submit.prevent="load">
                <label class="flex flex-col">
                    <span class="text-slate-600">{{ t('common.from') }}</span>
                    <input v-model="store.from" type="date" class="rounded border border-slate-300 px-2 py-0.5">
                </label>
                <label class="flex flex-col">
                    <span class="text-slate-600">{{ t('common.to') }}</span>
                    <input v-model="store.to" type="date" class="rounded border border-slate-300 px-2 py-0.5">
                </label>
                <button type="submit" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.apply') }}</button>
                <a :href="store.exportUrl" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.export_csv') }}</a>
                <a :href="store.exportPdfUrl" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('reports.export_pdf') }}</a>
            </form>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <table class="w-full border-collapse bg-white" :aria-busy="store.loading">
            <caption class="sr-only">{{ t('reports.trial_balance.title') }}</caption>
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="w-24 px-2 py-1.5 font-medium">{{ t('accounts.code') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('accounts.name') }}</th>
                    <th scope="col" class="w-40 px-2 py-1.5 text-right font-medium">{{ t('journal.debit') }}</th>
                    <th scope="col" class="w-40 px-2 py-1.5 text-right font-medium">{{ t('journal.credit') }}</th>
                    <th scope="col" class="w-40 px-2 py-1.5 text-right font-medium">{{ t('reports.trial_balance.net') }}</th>
                </tr>
            </thead>
            <tbody>
                <SkeletonRows v-if="store.trialBalance === null && store.loading" :columns="5" />
                <template v-else-if="store.trialBalance !== null">
                    <tr v-for="row in store.trialBalance.rows" :key="row.account.id" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-2 py-1 font-mono">{{ row.account.code }}</td>
                        <td class="px-2 py-1">
                            <RouterLink :to="{ name: 'account-ledger', params: { id: row.account.id } }" class="hover:underline">{{ row.account.name }}</RouterLink>
                        </td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="row.debit" blank-zero /></td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="row.credit" blank-zero /></td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="row.net" /></td>
                    </tr>
                    <tr v-if="store.trialBalance.rows.length === 0">
                        <td colspan="5" class="px-2 py-4 text-center text-slate-500">{{ t('reports.trial_balance.empty') }}</td>
                    </tr>
                </template>
            </tbody>
            <tfoot v-if="store.trialBalance !== null" class="border-t-2 border-slate-400 font-semibold">
                <tr>
                    <td colspan="2" class="px-2 py-1.5">{{ t('reports.total') }}</td>
                    <td class="px-2 py-1.5 text-right"><MoneyText :value="store.trialBalance.total_debit" /></td>
                    <td class="px-2 py-1.5 text-right"><MoneyText :value="store.trialBalance.total_credit" /></td>
                    <td class="px-2 py-1.5 text-right"><MoneyText :value="store.trialBalance.total_net" /></td>
                </tr>
                <tr>
                    <td colspan="5" class="px-2 pb-1.5 text-right font-normal" :class="store.trialBalance.total_net.amount === 0 ? 'text-green-800' : 'text-red-700'">
                        {{ store.trialBalance.total_net.amount === 0 ? t('reports.trial_balance.balanced') : t('reports.trial_balance.out_of_balance') }}
                    </td>
                </tr>
            </tfoot>
        </table>
    </section>
</template>
