<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import AuditTrail from '@/features/audit/AuditTrail.vue';
import { useSessionStore } from '@/features/auth/store';
import AllocationsTable from '@/features/documents/AllocationsTable.vue';
import DocumentPreview from '@/features/documents/DocumentPreview.vue';
import StatusBadge from '@/features/documents/StatusBadge.vue';
import type { PreviewModel } from '@/features/documents/types';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { todayIn } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import { parseAmount, toInput } from '@/lib/money';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import FormDialog from '@/ui/FormDialog.vue';
import MoneyText from '@/ui/MoneyText.vue';
import { creditNotesApi, invoicesApi } from './api';
import type { CreditNote, Invoice } from './types';

/**
 * One credit note (FR-3.5). Issued credit can be applied to any open
 * invoice of the customer, or left on account. Voiding reverses the note and
 * unwinds its applications first.
 */
const props = defineProps<{ id: number }>();

const router = useRouter();
const session = useSessionStore();
const timezone = computed(() => session.activeTenant?.timezone ?? 'UTC');

const note = ref<CreditNote | null>(null);
const loadError = ref<unknown>(null);
const historyKey = ref(0);

type Action = 'issue' | 'delete' | 'void';
const action = ref<Action | null>(null);
const busy = ref(false);
const actionError = ref<string | null>(null);
const allocateOnIssue = ref(true);
const voidDate = ref('');
let actionKey = newIdempotencyKey();

const applying = ref(false);
const openInvoices = ref<Invoice[]>([]);
const applyInvoiceId = ref<number | null>(null);
const applyAmount = ref('');
const applyError = ref<string | null>(null);
let applyKey = newIdempotencyKey();

async function load(): Promise<void> {
    loadError.value = null;
    try {
        note.value = await creditNotesApi.get(props.id);
    } catch (caught) {
        loadError.value = caught;
    }
}

watch(() => props.id, load, { immediate: true });

function ask(kind: Action): void {
    action.value = kind;
    actionError.value = null;
    actionKey = newIdempotencyKey();
    allocateOnIssue.value = note.value?.invoice !== null;
    voidDate.value = todayIn(timezone.value);
}

async function confirm(): Promise<void> {
    const current = note.value;
    if (current === null || action.value === null) {
        return;
    }
    busy.value = true;
    actionError.value = null;
    const options = { idempotencyKey: actionKey };
    try {
        if (action.value === 'issue') {
            await creditNotesApi.issue(current.id, allocateOnIssue.value && current.invoice !== null, options);
        } else if (action.value === 'void') {
            await creditNotesApi.void(current.id, voidDate.value || null, options);
        } else {
            await creditNotesApi.remove(current.id, options);
            action.value = null;
            await router.push({ name: 'credit-notes' });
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

const unapplied = computed(() => BigInt(note.value?.unallocated.amount ?? 0));
const selectedInvoice = computed(() => openInvoices.value.find((invoice) => invoice.id === applyInvoiceId.value) ?? null);

async function startApply(): Promise<void> {
    const current = note.value;
    if (current?.customer === null || current === null) {
        return;
    }
    applyError.value = null;
    applyKey = newIdempotencyKey();
    applying.value = true;
    try {
        openInvoices.value = (await invoicesApi.list({ party_id: current.customer.id, status: 'open', per_page: 100, sort: 'due_date' })).items;
        const first = openInvoices.value.find((invoice) => invoice.id === current.invoice?.id) ?? openInvoices.value[0] ?? null;
        applyInvoiceId.value = first?.id ?? null;
    } catch (caught) {
        applyError.value = errorMessage(caught);
    }
}

// Default the amount to what both sides allow.
watch(selectedInvoice, (invoice) => {
    if (invoice !== null && note.value !== null) {
        const open = BigInt(invoice.open.amount);
        applyAmount.value = toInput(open < unapplied.value ? open : unapplied.value, note.value.currency);
    }
});

async function apply(): Promise<void> {
    const current = note.value;
    const parsed = parseAmount(applyAmount.value, current?.currency ?? 'USD');
    if (current === null || applyInvoiceId.value === null || parsed.kind !== 'amount' || parsed.minor <= 0n) {
        applyError.value = t('payments.dialog.needs_amount');
        return;
    }
    busy.value = true;
    applyError.value = null;
    try {
        await creditNotesApi.allocate(current.id, { invoice_id: applyInvoiceId.value, amount: Number(parsed.minor), date: null }, { idempotencyKey: applyKey });
        applying.value = false;
        await load();
        historyKey.value++;
    } catch (caught) {
        applyError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

const preview = computed<PreviewModel | null>(() => {
    const current = note.value;
    if (current === null) {
        return null;
    }

    return {
        title: t('sales.credit_notes.document_title'),
        stamp: current.status === 'void' ? 'void' : current.status === 'draft' ? 'draft' : null,
        number: current.number,
        numberLabel: t('sales.credit_notes.number_label'),
        dates: [{ label: t('sales.invoices.issue_date'), value: current.issue_date }],
        reference: current.invoice?.number ?? current.reference,
        tenantName: session.activeTenant?.name ?? '',
        partyLabel: t('sales.credit_notes.credit_to'),
        party: current.customer === null ? null : { name: current.customer.name, lines: [], email: null },
        currency: current.currency,
        lines: (current.lines ?? []).map((line) => ({
            description: line.description,
            quantity: line.quantity,
            unitPrice: BigInt(line.unit_price.amount),
            taxRate: line.tax_rate?.rate ?? null,
            lineTotal: BigInt(line.line_total.amount),
        })),
        subtotal: BigInt(current.subtotal.amount),
        discount: BigInt(current.discount.amount),
        tax: BigInt(current.tax.amount),
        total: BigInt(current.total.amount),
        fxNote: null,
        notes: current.notes,
    };
});

const dialog = computed(() => {
    const current = note.value;
    const kind = action.value;
    if (current === null || kind === null) {
        return { title: '', message: '', confirm: '' };
    }
    const params = { number: current.number ?? '', total: current.total.formatted, customer: current.customer?.name ?? '' };

    return {
        title: t(`sales.credit_note_view.confirm.${kind}_title`, params),
        message: t(`sales.credit_note_view.confirm.${kind}_message`, params),
        confirm: t(`sales.actions.${kind}`),
    };
});
</script>

<template>
    <section class="space-y-4">
        <RouterLink :to="{ name: 'credit-notes' }" class="text-blue-800 hover:underline">{{ t('sales.credit_notes.title') }}</RouterLink>
        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>
        <div v-if="note === null && loadError === null" class="h-96 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <template v-if="note !== null && preview !== null">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <h1 class="flex items-center gap-2 text-lg font-semibold">
                        <span>{{ note.number === null ? t('sales.credit_note_view.draft_title') : t('sales.credit_note_view.title', { number: note.number }) }}</span>
                        <StatusBadge :status="note.status" />
                    </h1>
                    <p v-if="note.customer">
                        <RouterLink :to="{ name: 'customer', params: { id: note.customer.id } }" class="text-blue-800 hover:underline">{{ note.customer.name }}</RouterLink>
                        <template v-if="note.invoice">
                            · {{ t('sales.credit_notes.against') }}
                            <RouterLink :to="{ name: 'invoice', params: { id: note.invoice.id } }" class="font-mono text-blue-800 hover:underline">{{ note.invoice.number }}</RouterLink>
                        </template>
                    </p>
                </div>
                <div v-if="session.canWrite" class="flex flex-wrap gap-2">
                    <template v-if="note.status === 'draft'">
                        <RouterLink :to="{ name: 'credit-note-edit', params: { id: note.id } }" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.edit') }}</RouterLink>
                        <button type="button" class="rounded border border-red-300 px-3 py-1 text-red-800 hover:bg-red-50" @click="ask('delete')">{{ t('sales.actions.delete') }}</button>
                        <button type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="ask('issue')">{{ t('sales.actions.issue') }}</button>
                    </template>
                    <template v-else-if="note.status === 'issued'">
                        <button type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" @click="ask('void')">{{ t('sales.actions.void') }}</button>
                        <button v-if="unapplied > 0n" type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="startApply">
                            {{ t('sales.credit_note_view.apply') }}
                        </button>
                    </template>
                </div>
            </header>

            <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_24rem]">
                <DocumentPreview :model="preview" />
                <aside class="space-y-4">
                    <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 rounded border border-slate-300 bg-white p-3 tabular">
                        <dt class="text-slate-600">{{ t('documents.totals.total') }}</dt>
                        <dd class="text-right"><MoneyText :value="note.total" /></dd>
                        <template v-if="note.status !== 'draft'">
                            <dt class="font-semibold">{{ t('sales.credit_notes.unapplied') }}</dt>
                            <dd class="text-right font-semibold"><MoneyText :value="note.unallocated" /></dd>
                        </template>
                        <template v-if="note.journal_entry_id !== null">
                            <dt class="text-slate-600">{{ t('documents.journal_entry') }}</dt>
                            <dd class="text-right">
                                <RouterLink :to="{ name: 'journal-entry', params: { id: note.journal_entry_id } }" class="text-blue-800 hover:underline">{{ t('journal.view_entry') }}</RouterLink>
                            </dd>
                        </template>
                        <template v-if="note.void_entry_id !== null">
                            <dt class="text-slate-600">{{ t('documents.void_entry') }}</dt>
                            <dd class="text-right">
                                <RouterLink :to="{ name: 'journal-entry', params: { id: note.void_entry_id } }" class="text-blue-800 hover:underline">{{ t('journal.view_entry') }}</RouterLink>
                            </dd>
                        </template>
                    </dl>
                    <section v-if="note.status !== 'draft'" class="space-y-1.5">
                        <h2 class="font-semibold">{{ t('sales.credit_note_view.applied_to') }}</h2>
                        <AllocationsTable :allocations="note.allocations ?? []" side="target" />
                    </section>
                    <AuditTrail :id="note.id" type="credit-notes" :refresh-key="historyKey" />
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
            <label v-if="action === 'issue' && note?.invoice" class="flex items-center gap-2">
                <input v-model="allocateOnIssue" type="checkbox">
                {{ t('sales.credit_notes.apply_to', { number: note.invoice.number ?? '' }) }}
            </label>
            <div v-if="action === 'void'" class="grid grid-cols-[8rem_1fr] items-center gap-x-3">
                <label for="credit-void-date">{{ t('documents.void_date') }}</label>
                <input id="credit-void-date" v-model="voidDate" type="date" class="rounded border border-slate-300 px-2 py-1">
            </div>
        </ConfirmDialog>

        <FormDialog
            :open="applying"
            :title="t('sales.credit_note_view.apply_title', { number: note?.number ?? '' })"
            :saving="busy"
            :error="applyError"
            :submit-label="t('sales.credit_note_view.apply')"
            @submit="apply"
            @cancel="applying = false"
        >
            <p class="text-slate-600">{{ t('sales.credit_note_view.apply_help', { amount: note?.unallocated.formatted ?? '' }) }}</p>
            <div class="grid grid-cols-[8rem_1fr] items-center gap-x-3 gap-y-2">
                <label for="apply-invoice">{{ t('documents.allocations.invoice') }}</label>
                <select id="apply-invoice" v-model="applyInvoiceId" class="rounded border border-slate-300 px-2 py-1">
                    <option v-for="invoice in openInvoices" :key="invoice.id" :value="invoice.id">
                        {{ invoice.number }} · {{ t('sales.credit_note_view.open_amount', { amount: invoice.open.formatted }) }}
                    </option>
                </select>
                <label for="apply-amount">{{ t('payments.amount') }}</label>
                <input id="apply-amount" v-model="applyAmount" inputmode="decimal" class="w-36 rounded border border-slate-300 px-2 py-1 text-right tabular">
            </div>
            <p v-if="openInvoices.length === 0" class="text-slate-500">{{ t('payments.open_documents.none_invoice') }}</p>
        </FormDialog>
    </section>
</template>
