<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useAccountsStore } from '@/features/accounts/store';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import Combobox from '@/ui/Combobox.vue';
import MoneyText from '@/ui/MoneyText.vue';
import Pager from '@/ui/Pager.vue';
import { useReportsStore } from './store';

const route = useRoute();
const store = useReportsStore();
const accountsStore = useAccountsStore();
const accountId = ref<number | null>(null);
const page = ref(1);
const error = ref<unknown>(null);

async function load(nextPage = 1): Promise<void> {
    page.value = nextPage;
    error.value = null;
    try {
        await store.loadGeneralLedger(accountId.value, page.value);
        if (accountId.value === null && store.generalLedger) {
            accountId.value = store.generalLedger.account.id;
        }
    } catch (caught) {
        error.value = caught;
    }
}

onMounted(async () => {
    await accountsStore.load();
    if (typeof route.query.account_id === 'string') {
        accountId.value = Number(route.query.account_id) || null;
    }
    if (typeof route.query.from === 'string') {
        store.from = route.query.from;
    }
    if (typeof route.query.to === 'string') {
        store.to = route.query.to;
    }
    await load(1);
});
</script>

<template>
    <section class="max-w-5xl space-y-3">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-lg font-semibold">{{ t('reports.general_ledger.title') }}</h1>
                <p v-if="store.generalLedger" class="text-sm text-slate-600">
                    {{ store.generalLedger.account.code }} · {{ store.generalLedger.account.name }}
                </p>
            </div>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="load(1)">
                <div class="w-64 text-xs">
                    <label class="block text-slate-600" for="gl-account">{{ t('reports.account') }}</label>
                    <Combobox
                        v-model="accountId"
                        input-id="gl-account"
                        :options="accountsStore.postingOptions"
                        :label="t('reports.account')"
                    />
                </div>
                <label class="flex flex-col text-xs">
                    <span class="text-slate-600">{{ t('common.from') }}</span>
                    <input v-model="store.from" type="date" class="rounded border border-slate-300 px-2 py-1 text-sm">
                </label>
                <label class="flex flex-col text-xs">
                    <span class="text-slate-600">{{ t('common.to') }}</span>
                    <input v-model="store.to" type="date" class="rounded border border-slate-300 px-2 py-1 text-sm">
                </label>
                <button type="submit" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('common.apply') }}</button>
                <a :href="store.reportExportUrl('/reports/general-ledger', 'csv', { account_id: accountId, from: store.from || null, to: store.to || null })" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('common.export_csv') }}</a>
                <a :href="store.reportExportUrl('/reports/general-ledger', 'pdf', { account_id: accountId, from: store.from || null, to: store.to || null })" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">{{ t('reports.export_pdf') }}</a>
            </form>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <div v-if="store.generalLedger" class="overflow-hidden rounded border border-slate-300 bg-white">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-slate-300 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <th class="px-3 py-2">{{ t('common.date') }}</th>
                        <th class="px-3 py-2">{{ t('reports.general_ledger.entry') }}</th>
                        <th class="px-3 py-2">{{ t('common.description') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.general_ledger.debit') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.general_ledger.credit') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('reports.general_ledger.balance') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="border-b border-slate-200 bg-slate-50 font-medium">
                        <td class="px-3 py-1.5">{{ formatDate(store.generalLedger.from) }}</td>
                        <td class="px-3 py-1.5">—</td>
                        <td class="px-3 py-1.5">{{ t('reports.general_ledger.opening') }}</td>
                        <td class="px-3 py-1.5" />
                        <td class="px-3 py-1.5" />
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="store.generalLedger.opening" /></td>
                    </tr>
                    <tr v-for="line in store.generalLedger.lines" :key="line.line_id" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="whitespace-nowrap px-3 py-1.5">{{ formatDate(line.entry_date) }}</td>
                        <td class="px-3 py-1.5">
                            <RouterLink :to="`/journal/${line.entry_id}`" class="text-blue-700 hover:underline">#{{ line.entry_number }}</RouterLink>
                        </td>
                        <td class="px-3 py-1.5">{{ line.description }}</td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="line.debit" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="line.credit" blank-zero /></td>
                        <td class="px-3 py-1.5 text-right font-mono"><MoneyText :value="line.running" /></td>
                    </tr>
                    <tr class="border-t-2 border-slate-800 bg-slate-50 font-bold">
                        <td class="px-3 py-2">{{ formatDate(store.generalLedger.to) }}</td>
                        <td class="px-3 py-2">—</td>
                        <td class="px-3 py-2">{{ t('reports.general_ledger.closing') }}</td>
                        <td class="px-3 py-2" />
                        <td class="px-3 py-2" />
                        <td class="px-3 py-2 text-right font-mono"><MoneyText :value="store.generalLedger.closing" /></td>
                    </tr>
                </tbody>
            </table>
            <div class="border-t border-slate-200 p-2">
                <Pager
                    :meta="{ ...store.generalLedger.meta, from: null, to: null }"
                    @change="load"
                />
            </div>
        </div>
    </section>
</template>
