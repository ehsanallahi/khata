<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useAccountsStore } from '@/features/accounts/store';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import Combobox from '@/ui/Combobox.vue';
import MoneyText from '@/ui/MoneyText.vue';
import Pager from '@/ui/Pager.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { useJournalStore } from './store';

/**
 * FR-2.4: the journal, filtered by date range, account, status, amount and
 * free text, exportable to CSV with the same filters.
 */
const store = useJournalStore();
const accounts = useAccountsStore();
const session = useSessionStore();
const error = ref<unknown>(null);

async function load(page = 1): Promise<void> {
    error.value = null;
    try {
        await store.load(page);
    } catch (caught) {
        error.value = caught;
    }
}

onMounted(() => {
    void accounts.ensureLoaded();
    void load(store.page);
});

function apply(): void {
    if (!store.amountFilterInvalid) {
        void load(1);
    }
}

function clear(): void {
    store.clearFilters();
    void load(1);
}
</script>

<template>
    <section class="space-y-3">
        <header class="flex items-center justify-between">
            <h1 class="text-lg font-semibold">{{ t('journal.title') }}</h1>
            <div class="flex gap-2">
                <a :href="store.exportUrl" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.export_csv') }}</a>
                <RouterLink
                    v-if="session.canWrite"
                    :to="{ name: 'journal-new' }"
                    class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800"
                >
                    {{ t('journal.new') }}
                </RouterLink>
            </div>
        </header>

        <form class="flex flex-wrap items-end gap-3 rounded border border-slate-200 bg-white p-2" :aria-label="t('journal.filters.label')" @submit.prevent="apply">
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('common.from') }}</span>
                <input v-model="store.filters.from" type="date" class="rounded border border-slate-300 px-2 py-0.5">
            </label>
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('common.to') }}</span>
                <input v-model="store.filters.to" type="date" class="rounded border border-slate-300 px-2 py-0.5">
            </label>
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('journal.filters.status') }}</span>
                <select v-model="store.filters.status" class="rounded border border-slate-300 px-2 py-1">
                    <option value="">{{ t('journal.filters.any_status') }}</option>
                    <option value="draft">{{ t('journal.status.draft') }}</option>
                    <option value="posted">{{ t('journal.status.posted') }}</option>
                </select>
            </label>
            <div class="flex w-64 flex-col">
                <label for="filter-account" class="text-slate-600">{{ t('journal.account') }}</label>
                <div class="rounded border border-slate-300">
                    <Combobox
                        v-model="store.filters.account"
                        input-id="filter-account"
                        :label="t('journal.account')"
                        :placeholder="t('journal.filters.any_account')"
                        :options="accounts.allOptions"
                    />
                </div>
            </div>
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('journal.filters.amount_min') }}</span>
                <input v-model="store.filters.amountMin" inputmode="decimal" class="tabular w-28 rounded border border-slate-300 px-2 py-0.5 text-right">
            </label>
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('journal.filters.amount_max') }}</span>
                <input v-model="store.filters.amountMax" inputmode="decimal" class="tabular w-28 rounded border border-slate-300 px-2 py-0.5 text-right">
            </label>
            <label class="flex grow flex-col">
                <span class="text-slate-600">{{ t('journal.filters.search') }}</span>
                <input v-model="store.filters.q" type="search" :placeholder="t('journal.filters.search_placeholder')" class="rounded border border-slate-300 px-2 py-0.5">
            </label>
            <button type="submit" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" :disabled="store.amountFilterInvalid">{{ t('common.apply') }}</button>
            <button type="button" class="px-2 py-1 text-blue-800 hover:underline" @click="clear">{{ t('common.clear') }}</button>
            <p v-if="store.amountFilterInvalid" role="alert" class="w-full text-red-700">{{ t('journal.filters.amount_invalid') }}</p>
        </form>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <table class="w-full border-collapse bg-white" :aria-busy="store.loading">
            <caption class="sr-only">{{ t('journal.title') }}</caption>
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="w-20 px-2 py-1.5 font-medium">{{ t('journal.number') }}</th>
                    <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('journal.date') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('journal.description') }}</th>
                    <th scope="col" class="w-32 px-2 py-1.5 font-medium">{{ t('journal.reference') }}</th>
                    <th scope="col" class="w-24 px-2 py-1.5 font-medium">{{ t('journal.filters.status') }}</th>
                    <th scope="col" class="w-40 px-2 py-1.5 text-right font-medium">{{ t('journal.amount') }}</th>
                </tr>
            </thead>
            <tbody>
                <SkeletonRows v-if="store.meta === null && store.loading" :columns="6" />
                <tr v-for="entry in store.entries" v-else :key="entry.id" class="border-b border-slate-100 hover:bg-slate-50">
                    <td class="px-2 py-1 font-mono">
                        <RouterLink :to="{ name: 'journal-entry', params: { id: entry.id } }" class="text-blue-800 hover:underline">
                            {{ entry.entry_number ?? t('journal.draft_short') }}
                        </RouterLink>
                    </td>
                    <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(entry.entry_date) }}</td>
                    <td class="px-2 py-1">
                        <RouterLink :to="{ name: 'journal-entry', params: { id: entry.id } }" class="hover:underline">{{ entry.description }}</RouterLink>
                        <span v-if="entry.reverses_entry_id !== null" class="ml-1 text-xs text-slate-500">{{ t('journal.reversal_badge') }}</span>
                    </td>
                    <td class="px-2 py-1 text-slate-600">{{ entry.reference }}</td>
                    <td class="px-2 py-1">
                        <span :class="entry.status === 'posted' ? 'text-green-800' : 'text-amber-800'">{{ t(`journal.status.${entry.status}`) }}</span>
                        <span v-if="entry.reversed_by_entry_id !== null" class="ml-1 text-xs text-slate-500">{{ t('journal.reversed') }}</span>
                    </td>
                    <td class="px-2 py-1 text-right"><MoneyText :value="entry.total_debit" /></td>
                </tr>
                <tr v-if="store.meta !== null && store.entries.length === 0">
                    <td colspan="6" class="px-2 py-4 text-center text-slate-500">{{ t('journal.empty') }}</td>
                </tr>
            </tbody>
        </table>

        <Pager v-if="store.meta !== null && store.meta.last_page > 1" :meta="store.meta" @change="load" />
    </section>
</template>
