<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import AuditTrail from '@/features/audit/AuditTrail.vue';
import { useSessionStore } from '@/features/auth/store';
import AllocationsTable from '@/features/documents/AllocationsTable.vue';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { formatDate, todayIn } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import { formatMoney, toInput } from '@/lib/money';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import FormDialog from '@/ui/FormDialog.vue';
import MoneyText from '@/ui/MoneyText.vue';
import { applyOldestFirst, checkAllocations, toAllocationPayload, type AllocationRow, type OpenDocument } from './allocation';
import { paymentsApi } from './api';
import OpenDocumentsTable from './OpenDocumentsTable.vue';
import type { Payment } from './types';

/**
 * One payment (FR-5). Its unapplied remainder can be applied to open
 * documents later. Reversing posts a reversal and unwinds every application,
 * reopening what it settled (FR-5.4); there is no edit and no delete.
 */
const props = defineProps<{ id: number }>();

const session = useSessionStore();
const timezone = computed(() => session.activeTenant?.timezone ?? 'UTC');

const payment = ref<Payment | null>(null);
const loadError = ref<unknown>(null);
const historyKey = ref(0);

const reversing = ref(false);
const reverseDate = ref('');
const busy = ref(false);
const actionError = ref<string | null>(null);
let actionKey = newIdempotencyKey();

const applying = ref(false);
const documents = ref<OpenDocument[]>([]);
const rows = ref<AllocationRow[]>([]);
const applyError = ref<string | null>(null);
let applyKey = newIdempotencyKey();

async function load(): Promise<void> {
    loadError.value = null;
    try {
        payment.value = await paymentsApi.get(props.id);
    } catch (caught) {
        loadError.value = caught;
    }
}

watch(() => props.id, load, { immediate: true });

const unapplied = computed(() => BigInt(payment.value?.unallocated.amount ?? 0));
const currency = computed(() => payment.value?.currency ?? 'USD');
const check = computed(() => checkAllocations(unapplied.value, rows.value, documents.value, currency.value));

function askReverse(): void {
    reversing.value = true;
    actionError.value = null;
    actionKey = newIdempotencyKey();
    reverseDate.value = todayIn(timezone.value);
}

async function reverse(): Promise<void> {
    if (payment.value === null) {
        return;
    }
    busy.value = true;
    actionError.value = null;
    try {
        await paymentsApi.reverse(payment.value.id, reverseDate.value || null, { idempotencyKey: actionKey });
        reversing.value = false;
        await load();
        historyKey.value++;
    } catch (caught) {
        actionError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

async function startApply(): Promise<void> {
    const current = payment.value;
    if (current?.party == null) {
        return;
    }
    applyError.value = null;
    applyKey = newIdempotencyKey();
    rows.value = [];
    applying.value = true;
    try {
        documents.value = await paymentsApi.openDocuments(current.direction, current.party.id);
        const filled = applyOldestFirst(unapplied.value, documents.value);
        rows.value = [...filled].map(([documentId, amount]) => ({ documentId, amount: toInput(amount, currency.value) }));
    } catch (caught) {
        applyError.value = errorMessage(caught);
    }
}

watch(rows, () => {
    applyKey = newIdempotencyKey();
}, { deep: true });

async function apply(): Promise<void> {
    if (payment.value === null) {
        return;
    }
    const allocations = toAllocationPayload(rows.value, currency.value);
    if (allocations.length === 0 || check.value.invalidRows.size > 0 || check.value.overApplied) {
        applyError.value = check.value.overApplied ? t('payments.dialog.over_applied') : t('payments.dialog.row_too_much');
        return;
    }
    busy.value = true;
    applyError.value = null;
    try {
        await paymentsApi.allocate(payment.value.id, { allocations, date: null }, { idempotencyKey: applyKey });
        applying.value = false;
        await load();
        historyKey.value++;
    } catch (caught) {
        applyError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

const reverseMessage = computed(() =>
    t('payments.view.reverse_message', { number: payment.value?.number ?? '', amount: payment.value?.amount.formatted ?? '' }),
);
</script>

<template>
    <section class="space-y-4">
        <RouterLink :to="{ name: 'payments' }" class="text-blue-800 hover:underline">{{ t('payments.title') }}</RouterLink>
        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>
        <div v-if="payment === null && loadError === null" class="h-64 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <template v-if="payment !== null">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <h1 class="flex items-center gap-2 text-lg font-semibold">
                        <span>{{ t('payments.view.title', { number: payment.number ?? '' }) }}</span>
                        <span class="rounded px-1.5 text-xs font-medium" :class="payment.status === 'reversed' ? 'bg-slate-200 text-slate-700' : 'bg-green-100 text-green-900'">
                            {{ t(`payments.status.${payment.status}`) }}
                        </span>
                    </h1>
                    <p class="text-slate-600">
                        {{ t(`payments.directions.${payment.direction}`) }}
                        <template v-if="payment.party">
                            · <RouterLink :to="{ name: payment.party.type === 'customers' ? 'customer' : 'vendor', params: { id: payment.party.id } }" class="text-blue-800 hover:underline">{{ payment.party.name }}</RouterLink>
                        </template>
                    </p>
                </div>
                <div v-if="session.canWrite && payment.status === 'posted'" class="flex gap-2">
                    <button type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" @click="askReverse">{{ t('payments.view.reverse') }}</button>
                    <button v-if="unapplied > 0n" type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="startApply">{{ t('payments.view.apply') }}</button>
                </div>
            </header>

            <div class="grid items-start gap-4 lg:grid-cols-[24rem_minmax(0,1fr)]">
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded border border-slate-300 bg-white p-3">
                    <dt class="text-slate-600">{{ t('payments.date') }}</dt>
                    <dd class="text-right">{{ formatDate(payment.payment_date) }}</dd>
                    <dt class="text-slate-600">{{ t('payments.bank_account') }}</dt>
                    <dd class="text-right">{{ payment.bank_account?.name }}</dd>
                    <dt class="text-slate-600">{{ t('payments.method') }}</dt>
                    <dd class="text-right">{{ t(`payments.methods.${payment.method}`) }}</dd>
                    <template v-if="payment.reference">
                        <dt class="text-slate-600">{{ t('payments.reference') }}</dt>
                        <dd class="text-right">{{ payment.reference }}</dd>
                    </template>
                    <dt class="text-slate-600">{{ t('payments.amount') }}</dt>
                    <dd class="text-right tabular"><MoneyText :value="payment.amount" /></dd>
                    <template v-if="payment.bank_amount.currency !== payment.currency">
                        <dt class="text-slate-600">{{ t('payments.dialog.bank_amount') }}</dt>
                        <dd class="text-right tabular"><MoneyText :value="payment.bank_amount" /></dd>
                    </template>
                    <template v-if="payment.base_amount !== null && payment.base_amount.currency !== payment.currency">
                        <dt class="text-slate-600">{{ t('documents.base_total') }}</dt>
                        <dd class="text-right tabular"><MoneyText :value="payment.base_amount" /> <span class="text-xs text-slate-500">@ {{ payment.fx_rate }}</span></dd>
                    </template>
                    <dt class="text-slate-600">{{ t('payments.dialog.applied') }}</dt>
                    <dd class="text-right tabular"><MoneyText :value="payment.allocated" /></dd>
                    <dt class="font-semibold">{{ t('payments.unapplied') }}</dt>
                    <dd class="text-right font-semibold tabular"><MoneyText :value="payment.unallocated" /></dd>
                    <template v-if="payment.journal_entry_id !== null">
                        <dt class="text-slate-600">{{ t('documents.journal_entry') }}</dt>
                        <dd class="text-right"><RouterLink :to="{ name: 'journal-entry', params: { id: payment.journal_entry_id } }" class="text-blue-800 hover:underline">{{ t('journal.view_entry') }}</RouterLink></dd>
                    </template>
                    <template v-if="payment.reversal_entry_id !== null">
                        <dt class="text-slate-600">{{ t('payments.view.reversal_entry') }}</dt>
                        <dd class="text-right"><RouterLink :to="{ name: 'journal-entry', params: { id: payment.reversal_entry_id } }" class="text-blue-800 hover:underline">{{ t('journal.view_entry') }}</RouterLink></dd>
                    </template>
                    <p v-if="payment.notes" class="col-span-2 mt-2 whitespace-pre-line text-slate-700">{{ payment.notes }}</p>
                </dl>

                <div class="space-y-4">
                    <section class="space-y-1.5">
                        <h2 class="font-semibold">{{ t('payments.view.applied_to') }}</h2>
                        <AllocationsTable :allocations="payment.allocations ?? []" side="target" />
                    </section>
                    <AuditTrail :id="payment.id" type="payments" :refresh-key="historyKey" />
                </div>
            </div>
        </template>

        <ConfirmDialog
            :open="reversing"
            :title="t('payments.view.reverse_title', { number: payment?.number ?? '' })"
            :message="reverseMessage"
            :confirm-label="t('payments.view.reverse')"
            danger
            :busy="busy"
            :error="actionError"
            @confirm="reverse"
            @cancel="reversing = false"
        >
            <div class="grid grid-cols-[8rem_1fr] items-center gap-x-3">
                <label for="payment-reverse-date">{{ t('journal.reverse_date') }}</label>
                <input id="payment-reverse-date" v-model="reverseDate" type="date" class="rounded border border-slate-300 px-2 py-1">
            </div>
        </ConfirmDialog>

        <FormDialog
            v-if="payment !== null"
            :open="applying"
            :title="t('payments.view.apply_title', { number: payment.number ?? '' })"
            :saving="busy"
            :error="applyError"
            :submit-label="t('payments.view.apply')"
            width="xl"
            @submit="apply"
            @cancel="applying = false"
        >
            <p class="text-slate-600">{{ t('payments.view.apply_help', { amount: payment.unallocated.formatted }) }}</p>
            <OpenDocumentsTable
                v-model:rows="rows"
                :documents="documents"
                :currency="currency"
                :invalid-rows="check.invalidRows"
                :kind="payment.direction === 'received' ? 'invoice' : 'bill'"
                :disabled="busy"
            />
            <dl class="flex justify-end gap-6 tabular" aria-live="polite">
                <div class="flex gap-2"><dt class="text-slate-600">{{ t('payments.dialog.applied') }}</dt><dd>{{ formatMoney(check.applied, currency) }}</dd></div>
                <div class="flex gap-2">
                    <dt class="text-slate-600">{{ t('payments.dialog.remainder') }}</dt>
                    <dd :class="check.overApplied ? 'font-medium text-red-700' : ''">{{ formatMoney(check.remainder, currency) }}</dd>
                </div>
            </dl>
        </FormDialog>
    </section>
</template>
