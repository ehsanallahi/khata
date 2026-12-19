<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import AuditTrail from '@/features/audit/AuditTrail.vue';
import { useSessionStore } from '@/features/auth/store';
import AllocationsTable from '@/features/documents/AllocationsTable.vue';
import DocumentPreview from '@/features/documents/DocumentPreview.vue';
import StatusBadge from '@/features/documents/StatusBadge.vue';
import type { PreviewModel } from '@/features/documents/types';
import PaymentDialog from '@/features/payments/PaymentDialog.vue';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { formatDate, formatDateTime, todayIn } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import MoneyText from '@/ui/MoneyText.vue';
import { customersApi, invoicesApi } from './api';
import { ADDRESS_FIELDS, type Customer, type Invoice } from './types';

/**
 * One invoice (FR-3). A draft can be edited, deleted or issued. An issued
 * invoice takes payments and credit notes, can be sent and downloaded as a
 * PDF, and is voided by a reversal only while nothing is applied to it
 * (FR-3.4). Every action waits for the server and reloads the invoice.
 */
const props = defineProps<{ id: number }>();

const router = useRouter();
const session = useSessionStore();
const timezone = computed(() => session.activeTenant?.timezone ?? 'UTC');

const invoice = ref<Invoice | null>(null);
const customer = ref<Customer | null>(null);
const loadError = ref<unknown>(null);
const historyKey = ref(0);

type Action = 'issue' | 'delete' | 'send' | 'void';
const action = ref<Action | null>(null);
const busy = ref(false);
const actionError = ref<string | null>(null);
const voidDate = ref('');
let actionKey = newIdempotencyKey();

const paying = ref(false);
const pdfState = ref<'idle' | 'rendering' | 'slow'>('idle');
const pdfError = ref<string | null>(null);
let pdfTimer: number | undefined;

async function load(): Promise<void> {
    loadError.value = null;
    try {
        const loaded = await invoicesApi.get(props.id);
        invoice.value = loaded;
        customer.value = loaded.customer === null ? null : await customersApi.get(loaded.customer.id);
    } catch (caught) {
        loadError.value = caught;
    }
}

watch(() => props.id, load, { immediate: true });

function open(kind: Action): void {
    action.value = kind;
    actionError.value = null;
    actionKey = newIdempotencyKey();
    if (kind === 'void') {
        voidDate.value = todayIn(timezone.value);
    }
}

const dialog = computed(() => {
    const current = invoice.value;
    const kind = action.value;
    if (current === null || kind === null) {
        return { title: '', message: '', confirm: '' };
    }
    const params = {
        number: current.number ?? '',
        total: current.total.formatted,
        customer: current.customer?.name ?? '',
        email: current.customer?.email ?? '',
        date: current.issue_date,
    };

    return {
        title: t(`sales.invoice_view.confirm.${kind}_title`, params),
        message: t(`sales.invoice_view.confirm.${kind}_message`, params),
        confirm: t(`sales.actions.${kind}`),
    };
});

async function confirm(): Promise<void> {
    const current = invoice.value;
    if (current === null || action.value === null) {
        return;
    }
    busy.value = true;
    actionError.value = null;
    const options = { idempotencyKey: actionKey };
    try {
        switch (action.value) {
            case 'issue':
                await invoicesApi.issue(current.id, options);
                break;
            case 'send':
                await invoicesApi.send(current.id, options);
                break;
            case 'void':
                await invoicesApi.void(current.id, voidDate.value || null, options);
                break;
            case 'delete':
                await invoicesApi.remove(current.id, options);
                action.value = null;
                await router.push({ name: 'invoices' });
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

/** The PDF renders on a queue: poll until it is ready, then open it. */
async function downloadPdf(attempt = 0): Promise<void> {
    if (invoice.value === null) {
        return;
    }
    pdfError.value = null;
    window.clearTimeout(pdfTimer);
    try {
        const link = await invoicesApi.pdf(invoice.value.id);
        if (link.status === 'ready' && link.url !== undefined) {
            pdfState.value = 'idle';
            window.open(link.url, '_blank', 'noopener');
            return;
        }
        pdfState.value = attempt >= 10 ? 'slow' : 'rendering';
        if (attempt < 20) {
            pdfTimer = window.setTimeout(() => void downloadPdf(attempt + 1), 1500);
        }
    } catch (caught) {
        pdfState.value = 'idle';
        pdfError.value = errorMessage(caught);
    }
}

onBeforeUnmount(() => window.clearTimeout(pdfTimer));

async function onPaid(): Promise<void> {
    paying.value = false;
    await load();
    historyKey.value++;
}

const isDraft = computed(() => invoice.value?.status === 'draft');
const isIssued = computed(() => invoice.value?.status === 'issued');
const activeAllocations = computed(() => (invoice.value?.allocations ?? []).filter((allocation) => allocation.reversed_at === null));
const canVoid = computed(() => isIssued.value && activeAllocations.value.length === 0);
const openAmount = computed(() => invoice.value?.open.amount ?? 0);

const preview = computed<PreviewModel | null>(() => {
    const current = invoice.value;
    if (current === null) {
        return null;
    }
    const address = customer.value?.billing_address ?? null;
    const base = session.activeTenant?.base_currency ?? current.currency;

    return {
        title: t('sales.invoices.document_title'),
        stamp: current.status === 'void' ? 'void' : current.status === 'draft' ? 'draft' : null,
        number: current.number,
        numberLabel: t('sales.invoices.number_label'),
        dates: [
            { label: t('sales.invoices.issue_date'), value: current.issue_date },
            { label: t('sales.invoices.due_date'), value: current.due_date },
        ],
        reference: current.reference,
        tenantName: session.activeTenant?.name ?? '',
        partyLabel: t('sales.invoices.bill_to'),
        party:
            current.customer === null
                ? null
                : {
                      name: current.customer.name,
                      lines: ADDRESS_FIELDS.map((field) => address?.[field] ?? '').filter((line) => line !== ''),
                      email: current.customer.email,
                  },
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
        fxNote: current.currency === base ? null : t('documents.preview.fx_note', { currency: current.currency, rate: current.fx_rate, base }),
        notes: current.notes,
    };
});
</script>

<template>
    <section class="space-y-4">
        <RouterLink :to="{ name: 'invoices' }" class="text-blue-800 hover:underline">{{ t('sales.invoices.title') }}</RouterLink>

        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>
        <div v-if="invoice === null && loadError === null" class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_24rem]" aria-hidden="true">
            <div class="h-[32rem] animate-pulse rounded border border-slate-200 bg-white" />
            <div class="h-64 animate-pulse rounded border border-slate-200 bg-white" />
        </div>

        <template v-if="invoice !== null && preview !== null">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <h1 class="flex items-center gap-2 text-lg font-semibold">
                        <span>{{ invoice.number === null ? t('sales.invoice_view.draft_title') : t('sales.invoice_view.title', { number: invoice.number }) }}</span>
                        <StatusBadge :status="invoice.display_status" :overdue="invoice.is_overdue" />
                    </h1>
                    <p v-if="invoice.customer">
                        <RouterLink :to="{ name: 'customer', params: { id: invoice.customer.id } }" class="text-blue-800 hover:underline">{{ invoice.customer.name }}</RouterLink>
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button v-if="!isDraft" type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100 disabled:opacity-60" :disabled="pdfState !== 'idle'" @click="downloadPdf()">
                        {{ pdfState === 'idle' ? t('sales.actions.pdf') : t('sales.invoice_view.pdf_rendering') }}
                    </button>
                    <template v-if="session.canWrite && isDraft">
                        <RouterLink :to="{ name: 'invoice-edit', params: { id: invoice.id } }" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.edit') }}</RouterLink>
                        <button type="button" class="rounded border border-red-300 px-3 py-1 text-red-800 hover:bg-red-50" @click="open('delete')">{{ t('sales.actions.delete') }}</button>
                        <button type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="open('issue')">{{ t('sales.actions.issue') }}</button>
                    </template>
                    <template v-if="session.canWrite && isIssued">
                        <button type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" @click="open('send')">{{ invoice.sent_at === null ? t('sales.actions.send') : t('sales.actions.resend') }}</button>
                        <RouterLink :to="{ name: 'credit-note-new', query: { invoice: invoice.id } }" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('sales.actions.credit') }}</RouterLink>
                        <button
                            type="button"
                            class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100 disabled:opacity-50"
                            :disabled="!canVoid"
                            :title="canVoid ? undefined : t('sales.invoice_view.void_blocked')"
                            @click="open('void')"
                        >
                            {{ t('sales.actions.void') }}
                        </button>
                        <button v-if="openAmount > 0" type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="paying = true">
                            {{ t('sales.actions.record_payment') }}
                        </button>
                    </template>
                </div>
            </header>
            <p v-if="pdfState === 'slow'" role="status" class="text-amber-800">{{ t('sales.invoice_view.pdf_slow') }}</p>
            <p v-if="pdfError !== null" role="alert" class="text-red-700">{{ pdfError }}</p>

            <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_24rem]">
                <DocumentPreview :model="preview" />

                <aside class="space-y-4">
                    <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 rounded border border-slate-300 bg-white p-3 tabular">
                        <dt class="text-slate-600">{{ t('documents.totals.total') }}</dt>
                        <dd class="text-right"><MoneyText :value="invoice.total" /></dd>
                        <template v-if="!isDraft">
                            <dt class="text-slate-600">{{ t('sales.invoices.paid') }}</dt>
                            <dd class="text-right"><MoneyText :value="invoice.paid" /></dd>
                            <dt class="font-semibold">{{ t('sales.invoices.open') }}</dt>
                            <dd class="text-right font-semibold"><MoneyText :value="invoice.open" /></dd>
                        </template>
                        <template v-if="invoice.base_total !== null && invoice.base_total.currency !== invoice.currency">
                            <dt class="text-slate-600">{{ t('documents.base_total') }}</dt>
                            <dd class="text-right"><MoneyText :value="invoice.base_total" /></dd>
                        </template>
                        <dt class="text-slate-600">{{ t('sales.invoices.due_date') }}</dt>
                        <dd class="text-right" :class="invoice.is_overdue ? 'font-medium text-red-700' : ''">{{ formatDate(invoice.due_date) }}</dd>
                        <template v-if="invoice.sent_at">
                            <dt class="text-slate-600">{{ t('sales.invoice_view.sent') }}</dt>
                            <dd class="text-right">{{ formatDateTime(invoice.sent_at, timezone) }}</dd>
                        </template>
                        <template v-if="invoice.journal_entry_id !== null">
                            <dt class="text-slate-600">{{ t('documents.journal_entry') }}</dt>
                            <dd class="text-right">
                                <RouterLink :to="{ name: 'journal-entry', params: { id: invoice.journal_entry_id } }" class="text-blue-800 hover:underline">{{ t('journal.view_entry') }}</RouterLink>
                            </dd>
                        </template>
                        <template v-if="invoice.void_entry_id !== null">
                            <dt class="text-slate-600">{{ t('documents.void_entry') }}</dt>
                            <dd class="text-right">
                                <RouterLink :to="{ name: 'journal-entry', params: { id: invoice.void_entry_id } }" class="text-blue-800 hover:underline">{{ t('journal.view_entry') }}</RouterLink>
                            </dd>
                        </template>
                    </dl>

                    <section v-if="!isDraft" class="space-y-1.5">
                        <h2 class="font-semibold">{{ t('sales.invoice_view.payments_and_credits') }}</h2>
                        <AllocationsTable :allocations="invoice.allocations ?? []" side="source" />
                    </section>

                    <AuditTrail :id="invoice.id" type="invoices" :refresh-key="historyKey" />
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
                <label for="void-date">{{ t('documents.void_date') }}</label>
                <input id="void-date" v-model="voidDate" type="date" class="rounded border border-slate-300 px-2 py-1">
            </div>
        </ConfirmDialog>

        <PaymentDialog
            v-if="invoice !== null && invoice.customer !== null"
            :open="paying"
            direction="received"
            :party-id="invoice.customer.id"
            :document-id="invoice.id"
            @close="paying = false"
            @recorded="onPaid"
        />
    </section>
</template>
