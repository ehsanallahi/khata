<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import AuditTrail from '@/features/audit/AuditTrail.vue';
import { useSessionStore } from '@/features/auth/store';
import AllocationsTable from '@/features/documents/AllocationsTable.vue';
import AttachmentsPanel from '@/features/documents/AttachmentsPanel.vue';
import LinesTable from '@/features/documents/LinesTable.vue';
import StatusBadge from '@/features/documents/StatusBadge.vue';
import PaymentDialog from '@/features/payments/PaymentDialog.vue';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { formatDate, todayIn } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import MoneyText from '@/ui/MoneyText.vue';
import { billsApi } from './api';
import type { Bill } from './types';

/**
 * One bill (FR-4.1, FR-4.3): approve, pay, void while nothing is paid, and
 * attach receipts at any stage.
 */
const props = defineProps<{ id: number }>();

const router = useRouter();
const session = useSessionStore();
const timezone = computed(() => session.activeTenant?.timezone ?? 'UTC');

const bill = ref<Bill | null>(null);
const loadError = ref<unknown>(null);
const historyKey = ref(0);
const paying = ref(false);

type Action = 'approve' | 'delete' | 'void';
const action = ref<Action | null>(null);
const busy = ref(false);
const actionError = ref<string | null>(null);
const voidDate = ref('');
let actionKey = newIdempotencyKey();

async function load(): Promise<void> {
    loadError.value = null;
    try {
        bill.value = await billsApi.get(props.id);
    } catch (caught) {
        loadError.value = caught;
    }
}

watch(() => props.id, load, { immediate: true });

function ask(kind: Action): void {
    action.value = kind;
    actionError.value = null;
    actionKey = newIdempotencyKey();
    voidDate.value = todayIn(timezone.value);
}

async function confirm(): Promise<void> {
    const current = bill.value;
    if (current === null || action.value === null) {
        return;
    }
    busy.value = true;
    actionError.value = null;
    const options = { idempotencyKey: actionKey };
    try {
        if (action.value === 'approve') {
            await billsApi.approve(current.id, options);
        } else if (action.value === 'void') {
            await billsApi.void(current.id, voidDate.value || null, options);
        } else {
            await billsApi.remove(current.id, options);
            action.value = null;
            await router.push({ name: 'bills' });
            return;
        }
        action.value = null;
        await load();
        historyKey.value++;
    } catch (caught) {
        actionError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

async function onPaid(): Promise<void> {
    paying.value = false;
    await load();
    historyKey.value++;
}

const approved = computed(() => bill.value?.status === 'approved');
const canVoid = computed(() => approved.value && (bill.value?.allocations ?? []).every((allocation) => allocation.reversed_at !== null));
const dialog = computed(() => {
    const current = bill.value;
    const kind = action.value;
    if (current === null || kind === null) {
        return { title: '', message: '', confirm: '' };
    }
    const params = { number: current.number ?? '', total: current.total.formatted, vendor: current.vendor?.name ?? '' };

    return {
        title: t(`purchases.bill_view.confirm.${kind}_title`, params),
        message: t(`purchases.bill_view.confirm.${kind}_message`, params),
        confirm: t(`purchases.actions.${kind}`),
    };
});
</script>

<template>
    <section class="space-y-4">
        <RouterLink :to="{ name: 'bills' }" class="text-blue-800 hover:underline">{{ t('purchases.bills.title') }}</RouterLink>
        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>
        <div v-if="bill === null && loadError === null" class="h-96 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <template v-if="bill !== null">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <h1 class="flex items-center gap-2 text-lg font-semibold">
                        <span>{{ bill.number === null ? t('purchases.bill_view.draft_title') : t('purchases.bill_view.title', { number: bill.number }) }}</span>
                        <StatusBadge :status="bill.display_status" :overdue="bill.is_overdue" />
                    </h1>
                    <p>
                        <RouterLink v-if="bill.vendor" :to="{ name: 'vendor', params: { id: bill.vendor.id } }" class="text-blue-800 hover:underline">{{ bill.vendor.name }}</RouterLink>
                        <span v-if="bill.vendor_reference" class="text-slate-600"> · {{ t('purchases.bills.vendor_reference') }} {{ bill.vendor_reference }}</span>
                    </p>
                </div>
                <div v-if="session.canWrite" class="flex flex-wrap gap-2">
                    <template v-if="bill.status === 'draft'">
                        <RouterLink :to="{ name: 'bill-edit', params: { id: bill.id } }" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.edit') }}</RouterLink>
                        <button type="button" class="rounded border border-red-300 px-3 py-1 text-red-800 hover:bg-red-50" @click="ask('delete')">{{ t('purchases.actions.delete') }}</button>
                        <button type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="ask('approve')">{{ t('purchases.actions.approve') }}</button>
                    </template>
                    <template v-if="approved">
                        <button type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100 disabled:opacity-50" :disabled="!canVoid" :title="canVoid ? undefined : t('purchases.bill_view.void_blocked')" @click="ask('void')">
                            {{ t('purchases.actions.void') }}
                        </button>
                        <button v-if="bill.open.amount > 0" type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="paying = true">
                            {{ t('purchases.actions.pay') }}
                        </button>
                    </template>
                </div>
            </header>

            <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_24rem]">
                <div class="space-y-4">
                    <LinesTable :document="bill" :account-label="t('purchases.editor.expense_account')" />
                    <p v-if="bill.notes" class="whitespace-pre-line rounded border border-slate-200 bg-white p-3">{{ bill.notes }}</p>
                    <AttachmentsPanel :attachments="bill.attachments ?? []" :upload-path="`/bills/${bill.id}/attachments`" :can-write="session.canWrite" @changed="load" />
                </div>
                <aside class="space-y-4">
                    <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 rounded border border-slate-300 bg-white p-3 tabular">
                        <dt class="text-slate-600">{{ t('purchases.bills.bill_date') }}</dt>
                        <dd class="text-right">{{ formatDate(bill.bill_date) }}</dd>
                        <dt class="text-slate-600">{{ t('purchases.bills.due_date') }}</dt>
                        <dd class="text-right" :class="bill.is_overdue ? 'font-medium text-red-700' : ''">{{ formatDate(bill.due_date) }}</dd>
                        <dt class="text-slate-600">{{ t('documents.totals.total') }}</dt>
                        <dd class="text-right"><MoneyText :value="bill.total" /></dd>
                        <template v-if="bill.status !== 'draft'">
                            <dt class="text-slate-600">{{ t('purchases.bills.paid') }}</dt>
                            <dd class="text-right"><MoneyText :value="bill.paid" /></dd>
                            <dt class="font-semibold">{{ t('purchases.bills.open') }}</dt>
                            <dd class="text-right font-semibold"><MoneyText :value="bill.open" /></dd>
                        </template>
                        <template v-if="bill.base_total !== null && bill.base_total.currency !== bill.currency">
                            <dt class="text-slate-600">{{ t('documents.base_total') }}</dt>
                            <dd class="text-right"><MoneyText :value="bill.base_total" /></dd>
                        </template>
                        <template v-if="bill.journal_entry_id !== null">
                            <dt class="text-slate-600">{{ t('documents.journal_entry') }}</dt>
                            <dd class="text-right"><RouterLink :to="{ name: 'journal-entry', params: { id: bill.journal_entry_id } }" class="text-blue-800 hover:underline">{{ t('journal.view_entry') }}</RouterLink></dd>
                        </template>
                        <template v-if="bill.void_entry_id !== null">
                            <dt class="text-slate-600">{{ t('documents.void_entry') }}</dt>
                            <dd class="text-right"><RouterLink :to="{ name: 'journal-entry', params: { id: bill.void_entry_id } }" class="text-blue-800 hover:underline">{{ t('journal.view_entry') }}</RouterLink></dd>
                        </template>
                    </dl>
                    <section v-if="bill.status !== 'draft'" class="space-y-1.5">
                        <h2 class="font-semibold">{{ t('purchases.bill_view.payments') }}</h2>
                        <AllocationsTable :allocations="bill.allocations ?? []" side="source" />
                    </section>
                    <AuditTrail :id="bill.id" type="bills" :refresh-key="historyKey" />
                </aside>
            </div>
        </template>

        <ConfirmDialog
            :open="action !== null"
            :title="dialog.title"
            :message="dialog.message"
            :confirm-label="dialog.confirm"
            :danger="action === 'delete' || action === 'void'"
            :busy="busy"
            :error="actionError"
            @confirm="confirm"
            @cancel="action = null"
        >
            <div v-if="action === 'void'" class="grid grid-cols-[8rem_1fr] items-center gap-x-3">
                <label for="bill-void-date">{{ t('documents.void_date') }}</label>
                <input id="bill-void-date" v-model="voidDate" type="date" class="rounded border border-slate-300 px-2 py-1">
            </div>
        </ConfirmDialog>

        <PaymentDialog
            v-if="bill !== null && bill.vendor !== null"
            :open="paying"
            direction="made"
            :party-id="bill.vendor.id"
            :document-id="bill.id"
            @close="paying = false"
            @recorded="onPaid"
        />
    </section>
</template>
