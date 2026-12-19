<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import AuditTrail from '@/features/audit/AuditTrail.vue';
import { useSessionStore } from '@/features/auth/store';
import AttachmentsPanel from '@/features/documents/AttachmentsPanel.vue';
import LinesTable from '@/features/documents/LinesTable.vue';
import StatusBadge from '@/features/documents/StatusBadge.vue';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { formatDate, todayIn } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import { expensesApi } from './api';
import type { Expense } from './types';

/** One expense (FR-4.2, FR-4.3): its lines, receipts, and void by reversal. */
const props = defineProps<{ id: number }>();

const session = useSessionStore();
const expense = ref<Expense | null>(null);
const loadError = ref<unknown>(null);
const historyKey = ref(0);

const voiding = ref(false);
const voidDate = ref('');
const busy = ref(false);
const actionError = ref<string | null>(null);
let actionKey = newIdempotencyKey();

async function load(): Promise<void> {
    loadError.value = null;
    try {
        expense.value = await expensesApi.get(props.id);
    } catch (caught) {
        loadError.value = caught;
    }
}

watch(() => props.id, load, { immediate: true });

function askVoid(): void {
    voiding.value = true;
    actionError.value = null;
    actionKey = newIdempotencyKey();
    voidDate.value = todayIn(session.activeTenant?.timezone ?? 'UTC');
}

async function confirmVoid(): Promise<void> {
    if (expense.value === null) {
        return;
    }
    busy.value = true;
    actionError.value = null;
    try {
        await expensesApi.void(expense.value.id, voidDate.value || null, { idempotencyKey: actionKey });
        voiding.value = false;
        await load();
        historyKey.value++;
    } catch (caught) {
        actionError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

const voidMessage = computed(() => t('purchases.expenses.void_message', { number: expense.value?.number ?? '', total: expense.value?.total.formatted ?? '' }));
</script>

<template>
    <section class="space-y-4">
        <RouterLink :to="{ name: 'expenses' }" class="text-blue-800 hover:underline">{{ t('purchases.expenses.title') }}</RouterLink>
        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>
        <div v-if="expense === null && loadError === null" class="h-80 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <template v-if="expense !== null">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <h1 class="flex items-center gap-2 text-lg font-semibold">
                        <span>{{ t('purchases.expenses.view_title', { number: expense.number ?? '' }) }}</span>
                        <StatusBadge :status="expense.status" />
                    </h1>
                    <p class="text-slate-600">
                        {{ formatDate(expense.expense_date) }} · {{ t('purchases.expenses.paid_from_name', { bank: expense.bank_account?.name ?? '' }) }}
                        <template v-if="expense.vendor">
                            · <RouterLink :to="{ name: 'vendor', params: { id: expense.vendor.id } }" class="text-blue-800 hover:underline">{{ expense.vendor.name }}</RouterLink>
                        </template>
                    </p>
                </div>
                <div class="flex gap-2">
                    <RouterLink v-if="expense.journal_entry_id !== null" :to="{ name: 'journal-entry', params: { id: expense.journal_entry_id } }" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">
                        {{ t('documents.journal_entry') }}
                    </RouterLink>
                    <button v-if="session.canWrite && expense.status === 'posted'" type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" @click="askVoid">
                        {{ t('purchases.actions.void') }}
                    </button>
                </div>
            </header>

            <LinesTable :document="expense" :account-label="t('purchases.editor.expense_account')" />
            <p v-if="expense.notes" class="whitespace-pre-line rounded border border-slate-200 bg-white p-3">{{ expense.notes }}</p>
            <AttachmentsPanel :attachments="expense.attachments ?? []" :upload-path="`/expenses/${expense.id}/attachments`" :can-write="session.canWrite" @changed="load" />
            <AuditTrail :id="expense.id" type="expenses" :refresh-key="historyKey" />
        </template>

        <ConfirmDialog
            :open="voiding"
            :title="t('purchases.expenses.void_title')"
            :message="voidMessage"
            :confirm-label="t('purchases.actions.void')"
            danger
            :busy="busy"
            :error="actionError"
            @confirm="confirmVoid"
            @cancel="voiding = false"
        >
            <div class="grid grid-cols-[8rem_1fr] items-center gap-x-3">
                <label for="expense-void-date">{{ t('documents.void_date') }}</label>
                <input id="expense-void-date" v-model="voidDate" type="date" class="rounded border border-slate-300 px-2 py-1">
            </div>
        </ConfirmDialog>
    </section>
</template>
