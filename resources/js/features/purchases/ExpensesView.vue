<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import DocumentFiltersBar from '@/features/documents/DocumentFiltersBar.vue';
import StatusBadge from '@/features/documents/StatusBadge.vue';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import MoneyText from '@/ui/MoneyText.vue';
import Pager from '@/ui/Pager.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { usePurchasesStore } from './store';

/** Expenses (FR-4.2): spending paid on the spot from a bank or cash account. */
const store = usePurchasesStore();
const session = useSessionStore();
const list = store.expenses;
const error = ref<unknown>(null);

const statuses = computed(() => [
    { value: '', label: t('documents.filters.any') },
    { value: 'posted', label: t('documents.status.posted') },
    { value: 'void', label: t('documents.status.void') },
]);

async function load(page = 1): Promise<void> {
    error.value = null;
    try {
        await list.load(page);
    } catch (caught) {
        error.value = caught;
    }
}

onMounted(() => {
    void store.ensurePicker();
    void load(list.page);
});

function clear(): void {
    list.reset();
    void load(1);
}
</script>

<template>
    <section class="space-y-3">
        <header class="flex items-center justify-between">
            <h1 class="text-lg font-semibold">{{ t('purchases.expenses.title') }}</h1>
            <RouterLink v-if="session.canWrite" :to="{ name: 'expense-new' }" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800">{{ t('purchases.expenses.new') }}</RouterLink>
        </header>
        <DocumentFiltersBar
            :filters="list.filters"
            :statuses="statuses"
            :party-label="t('purchases.vendor')"
            :parties="store.vendorOptions"
            id-prefix="expenses"
            @change="Object.assign(list.filters, $event)"
            @apply="load(1)"
            @clear="clear"
        />
        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <table class="w-full border-collapse bg-white" :aria-busy="list.loading">
            <caption class="sr-only">{{ t('purchases.expenses.title') }}</caption>
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="w-32 px-2 py-1.5 font-medium">{{ t('purchases.expenses.number') }}</th>
                    <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('purchases.expenses.date') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('purchases.vendor') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('payments.bank_account') }}</th>
                    <th scope="col" class="w-24 px-2 py-1.5 font-medium">{{ t('documents.filters.status') }}</th>
                    <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('documents.totals.total') }}</th>
                </tr>
            </thead>
            <tbody>
                <SkeletonRows v-if="list.loading && list.items.length === 0" :columns="6" />
                <tr v-for="expense in list.items" :key="expense.id" class="border-b border-slate-100 hover:bg-slate-50">
                    <td class="px-2 py-1 font-mono">
                        <RouterLink :to="{ name: 'expense', params: { id: expense.id } }" class="text-blue-800 hover:underline">{{ expense.number }}</RouterLink>
                    </td>
                    <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(expense.expense_date) }}</td>
                    <td class="px-2 py-1">{{ expense.vendor?.name ?? '—' }}</td>
                    <td class="px-2 py-1 text-slate-600">{{ expense.bank_account?.name }}</td>
                    <td class="px-2 py-1"><StatusBadge :status="expense.status" /></td>
                    <td class="px-2 py-1 text-right"><MoneyText :value="expense.total" /></td>
                </tr>
                <tr v-if="!list.loading && list.items.length === 0">
                    <td colspan="6" class="px-2 py-4 text-center text-slate-500">{{ t('purchases.expenses.empty') }}</td>
                </tr>
            </tbody>
        </table>
        <Pager v-if="list.meta !== null && list.meta.last_page > 1" :meta="list.meta" @change="load" />
    </section>
</template>
