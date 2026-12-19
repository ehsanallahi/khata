<script setup lang="ts">
import { ref, watch } from 'vue';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import MoneyText from '@/ui/MoneyText.vue';
import Pager from '@/ui/Pager.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { accountsApi } from './api';
import type { LedgerDocument } from './types';

/**
 * One account's posted lines with a running balance (SRS §7
 * /accounts/{id}/ledger). Each line links to its journal entry.
 */
const props = defineProps<{ id: number }>();

const from = ref('');
const to = ref('');
const page = ref(1);
const ledger = ref<LedgerDocument | null>(null);
const loading = ref(false);
const error = ref<unknown>(null);

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        ledger.value = await accountsApi.ledger(props.id, {
            from: from.value === '' ? null : from.value,
            to: to.value === '' ? null : to.value,
            page: page.value,
        });
    } catch (caught) {
        error.value = caught;
    } finally {
        loading.value = false;
    }
}

watch(() => props.id, () => {
    page.value = 1;
    void load();
}, { immediate: true });

function applyRange(): void {
    page.value = 1;
    void load();
}

function goTo(next: number): void {
    page.value = next;
    void load();
}
</script>

<template>
    <section class="space-y-3">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <RouterLink :to="{ name: 'accounts' }" class="text-blue-800 hover:underline">{{ t('accounts.title') }}</RouterLink>
                <h1 class="text-lg font-semibold">
                    <template v-if="ledger">{{ ledger.meta.account.code }} · {{ ledger.meta.account.name }}</template>
                    <template v-else>{{ t('accounts.ledger.title') }}</template>
                </h1>
            </div>
            <form class="flex items-end gap-3" @submit.prevent="applyRange">
                <label class="flex flex-col">
                    <span class="text-slate-600">{{ t('common.from') }}</span>
                    <input v-model="from" type="date" class="rounded border border-slate-300 px-2 py-0.5">
                </label>
                <label class="flex flex-col">
                    <span class="text-slate-600">{{ t('common.to') }}</span>
                    <input v-model="to" type="date" class="rounded border border-slate-300 px-2 py-0.5">
                </label>
                <button type="submit" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.apply') }}</button>
            </form>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <table class="w-full border-collapse bg-white" :aria-busy="loading">
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('journal.date') }}</th>
                    <th scope="col" class="w-20 px-2 py-1.5 font-medium">{{ t('journal.number') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('journal.description') }}</th>
                    <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('journal.debit') }}</th>
                    <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('journal.credit') }}</th>
                    <th scope="col" class="w-40 px-2 py-1.5 text-right font-medium">{{ t('accounts.balance') }}</th>
                </tr>
            </thead>
            <tbody>
                <SkeletonRows v-if="ledger === null && loading" :columns="6" />
                <template v-else-if="ledger !== null">
                    <tr class="border-b border-slate-200 bg-slate-50 text-slate-600">
                        <td colspan="5" class="px-2 py-1">{{ t('accounts.ledger.opening') }}</td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="ledger.meta.opening_balance" /></td>
                    </tr>
                    <tr v-for="line in ledger.data" :key="line.id" class="border-b border-slate-100 hover:bg-slate-50">
                        <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(line.attributes.entry_date) }}</td>
                        <td class="px-2 py-1">
                            <RouterLink :to="{ name: 'journal-entry', params: { id: line.attributes.entry_id } }" class="font-mono text-blue-800 hover:underline">
                                {{ line.attributes.entry_number }}
                            </RouterLink>
                        </td>
                        <td class="px-2 py-1">
                            {{ line.attributes.description }}
                            <span v-if="line.attributes.memo" class="text-slate-500"> — {{ line.attributes.memo }}</span>
                        </td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="line.attributes.debit" blank-zero /></td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="line.attributes.credit" blank-zero /></td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="line.attributes.balance" /></td>
                    </tr>
                    <tr v-if="ledger.data.length === 0">
                        <td colspan="6" class="px-2 py-3 text-center text-slate-500">{{ t('accounts.ledger.empty') }}</td>
                    </tr>
                    <tr class="border-t border-slate-300 font-medium">
                        <td colspan="5" class="px-2 py-1">{{ t('accounts.ledger.closing') }}</td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="ledger.meta.closing_balance" /></td>
                    </tr>
                </template>
            </tbody>
        </table>

        <Pager v-if="ledger !== null && ledger.meta.last_page > 1" :meta="ledger.meta" @change="goTo" />
    </section>
</template>
