<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAccountsStore } from '@/features/accounts/store';
import { useSessionStore } from '@/features/auth/store';
import DocumentPreview from '@/features/documents/DocumentPreview.vue';
import LineItemsGrid from '@/features/documents/LineItemsGrid.vue';
import { blankLine, fromDocumentLines } from '@/features/documents/lines';
import TotalsPanel from '@/features/documents/TotalsPanel.vue';
import type { PreviewModel, TaxOption } from '@/features/documents/types';
import { useDraftForm } from '@/features/documents/useDraftForm';
import { useLineEditor } from '@/features/documents/useLineEditor';
import { useSettingsStore } from '@/features/settings/store';
import { t } from '@/i18n';
import { todayIn } from '@/lib/dates';
import { errorMessage, fieldError } from '@/lib/errors';
import { formatMoney, toInput } from '@/lib/money';
import Combobox from '@/ui/Combobox.vue';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import { creditNotesApi, invoicesApi } from './api';
import { useSalesStore } from './store';
import { ADDRESS_FIELDS, type CreditNotePayload, type Invoice } from './types';

/**
 * A credit note (FR-3.5): the reverse of an invoice, in whole or in part.
 * Started from an invoice it copies that invoice's lines, to edit down for a
 * partial credit, and takes its exchange rate. Issuing can apply the credit
 * to the invoice or leave it open on the customer's account.
 */
const props = defineProps<{ id: number | null }>();

const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const accounts = useAccountsStore();
const settings = useSettingsStore();
const sales = useSalesStore();

const base = computed(() => session.activeTenant?.base_currency ?? 'USD');
const timezone = computed(() => session.activeTenant?.timezone ?? 'UTC');

const customerId = ref<number | null>(null);
const invoiceId = ref<number | null>(null);
const issueDate = ref(todayIn(timezone.value));
const reference = ref('');
const notes = ref('');
const fxRate = ref('');
const draftId = ref<number | null>(props.id);
const invoices = ref<Invoice[]>([]);

const loading = ref(true);
const attempted = ref(false);
const error = ref<unknown>(null);
const confirmIssue = ref(false);
const applyToInvoice = ref(true);

const customer = computed(() => sales.pickerCustomers.find((candidate) => candidate.id === customerId.value) ?? null);
const currency = computed(() => customer.value?.currency ?? base.value);
const foreign = computed(() => currency.value !== base.value);
const invoice = computed(() => invoices.value.find((candidate) => candidate.id === invoiceId.value) ?? null);
const taxRates = computed<TaxOption[]>(() => settings.activeTaxRates.map(({ id, name, rate }) => ({ id, name, rate })));
const editor = useLineEditor(currency, taxRates);

const accountOptions = computed(() => {
    const income = accounts.postingOptions.filter((option) => accounts.byId.get(option.id)?.type === 'income');

    return [...income, ...accounts.postingOptions.filter((option) => accounts.byId.get(option.id)?.type !== 'income')];
});

const draft = useDraftForm(
    () => ({ c: customerId.value, v: invoiceId.value, i: issueDate.value, r: reference.value, n: notes.value, f: fxRate.value, ...editor.snapshot.value }),
    () => onSave(),
);

async function loadInvoices(): Promise<void> {
    invoices.value =
        customerId.value === null ? [] : (await invoicesApi.list({ party_id: customerId.value, status: 'issued', per_page: 100, sort: '-date' })).items;
}

onMounted(async () => {
    try {
        await Promise.all([accounts.ensureLoaded(), settings.ensureReference(), sales.ensurePicker()]);
        if (props.id !== null) {
            const note = await creditNotesApi.get(props.id);
            if (note.status !== 'draft') {
                await router.replace({ name: 'credit-note', params: { id: note.id } });
                return;
            }
            customerId.value = note.customer?.id ?? null;
            invoiceId.value = note.invoice?.id ?? null;
            issueDate.value = note.issue_date;
            reference.value = note.reference ?? '';
            notes.value = note.notes ?? '';
            fxRate.value = note.currency === base.value ? '' : note.fx_rate;
            editor.discount.value = note.discount.amount === 0 ? '' : toInput(note.discount.amount, note.currency);
            editor.lines.value = fromDocumentLines(note.lines ?? [], note.currency);
            await loadInvoices();
        } else if (route.query.invoice !== undefined) {
            // From an invoice: same customer, its lines to edit down, its rate.
            const source = await invoicesApi.get(Number(route.query.invoice));
            customerId.value = source.customer?.id ?? null;
            await loadInvoices();
            invoiceId.value = source.id;
            reference.value = source.number ?? '';
            fxRate.value = source.currency === base.value ? '' : source.fx_rate;
            editor.lines.value = fromDocumentLines(source.lines ?? [], source.currency);
        } else {
            editor.lines.value = [blankLine({ accountId: accountOptions.value[0]?.id ?? null })];
        }
    } catch (caught) {
        error.value = caught;
    } finally {
        loading.value = false;
        draft.markSaved();
    }
});

watch(customerId, (next, previous) => {
    if (!loading.value && next !== previous) {
        invoiceId.value = null;
        void loadInvoices();
    }
});

const blockedReason = computed(() => {
    if (customerId.value === null) {
        return t('sales.editor.needs_customer');
    }
    if (issueDate.value === '') {
        return t('sales.editor.needs_date');
    }
    switch (editor.blocker.value) {
        case 'lines':
            return t('documents.editor.needs_lines');
        case 'discount':
            return t('errors.code.invalid_discount');
        case 'total':
            return t('errors.code.document_total_zero');
        default:
            return null;
    }
});

function payload(): CreditNotePayload {
    return {
        customer_id: customerId.value ?? 0,
        invoice_id: invoiceId.value,
        issue_date: issueDate.value,
        reference: reference.value.trim() || null,
        discount: Number(editor.discountMinor.value ?? 0n),
        fx_rate: foreign.value && fxRate.value.trim() !== '' ? fxRate.value.trim() : null,
        notes: notes.value.trim() || null,
        lines: editor.payloadLines(),
    };
}

async function saveDraft(): Promise<number | null> {
    attempted.value = true;
    if (blockedReason.value !== null) {
        return null;
    }
    draft.saving.value = true;
    error.value = null;
    try {
        const note =
            draftId.value === null
                ? await creditNotesApi.create(payload(), { idempotencyKey: draft.saveKey() })
                : await creditNotesApi.update(draftId.value, payload(), { idempotencyKey: draft.saveKey() });
        draftId.value = note.id;
        draft.markSaved();

        return note.id;
    } catch (caught) {
        error.value = caught;

        return null;
    } finally {
        draft.saving.value = false;
    }
}

async function onSave(): Promise<void> {
    const id = await saveDraft();
    if (id !== null) {
        await router.push({ name: 'credit-note', params: { id } });
    }
}

function onSaveAndIssue(): void {
    attempted.value = true;
    if (blockedReason.value === null) {
        applyToInvoice.value = invoiceId.value !== null;
        confirmIssue.value = true;
    }
}

async function issue(): Promise<void> {
    const id = await saveDraft();
    if (id === null) {
        confirmIssue.value = false;
        return;
    }
    draft.saving.value = true;
    try {
        await creditNotesApi.issue(id, applyToInvoice.value && invoiceId.value !== null, { idempotencyKey: draft.postKey() });
        draft.renewPostKey();
        confirmIssue.value = false;
        await router.push({ name: 'credit-note', params: { id } });
    } catch (caught) {
        error.value = caught;
        confirmIssue.value = false;
    } finally {
        draft.saving.value = false;
    }
}

const preview = computed<PreviewModel>(() => {
    const address = customer.value?.billing_address ?? null;
    const calc = editor.calculation.value;

    return {
        title: t('sales.credit_notes.document_title'),
        stamp: 'draft',
        number: null,
        numberLabel: t('sales.credit_notes.number_label'),
        dates: [{ label: t('sales.invoices.issue_date'), value: issueDate.value }],
        reference: invoice.value?.number ?? (reference.value.trim() || null),
        tenantName: session.activeTenant?.name ?? '',
        partyLabel: t('sales.credit_notes.credit_to'),
        party:
            customer.value === null
                ? null
                : { name: customer.value.name, lines: ADDRESS_FIELDS.map((field) => address?.[field] ?? '').filter((line) => line !== ''), email: customer.value.email },
        currency: currency.value,
        lines: editor.previewLines.value,
        subtotal: calc.subtotal,
        discount: calc.discount,
        tax: calc.tax,
        total: calc.total,
        fxNote: foreign.value && fxRate.value.trim() !== '' ? t('documents.preview.fx_note', { currency: currency.value, rate: fxRate.value.trim(), base: base.value }) : null,
        notes: notes.value.trim() || null,
    };
});
</script>

<template>
    <section class="space-y-3" @keydown="draft.onKeydown">
        <header class="flex items-center justify-between gap-3">
            <div>
                <RouterLink :to="{ name: 'credit-notes' }" class="text-blue-800 hover:underline">{{ t('sales.credit_notes.title') }}</RouterLink>
                <h1 class="text-lg font-semibold">{{ id === null ? t('sales.editor.new_credit_note') : t('sales.editor.edit_credit_note') }}</h1>
            </div>
            <span v-if="draft.dirty.value" class="text-slate-500">{{ t('common.unsaved') }}</span>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>
        <div v-if="loading" class="h-96 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <div v-else class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_32rem]">
            <form class="space-y-3" novalidate @submit.prevent="onSave">
                <div class="grid max-w-4xl grid-cols-[7rem_1fr_7rem_12rem] items-center gap-x-3 gap-y-2 rounded border border-slate-200 bg-white p-3">
                    <label for="credit-customer">{{ t('sales.customer') }}</label>
                    <div class="rounded border border-slate-300">
                        <Combobox v-model="customerId" input-id="credit-customer" :label="t('sales.customer')" :options="sales.customerOptions" :invalid="attempted && customerId === null" />
                    </div>
                    <span class="text-slate-600">{{ t('documents.currency') }}</span>
                    <span class="font-mono">{{ currency }}</span>

                    <label for="credit-invoice">{{ t('sales.credit_notes.invoice') }}</label>
                    <select id="credit-invoice" v-model="invoiceId" class="rounded border border-slate-300 px-2 py-1" :disabled="customerId === null">
                        <option :value="null">{{ t('sales.credit_notes.no_invoice') }}</option>
                        <option v-for="candidate in invoices" :key="candidate.id" :value="candidate.id">
                            {{ candidate.number }} · {{ candidate.total.formatted }}
                        </option>
                    </select>
                    <label for="credit-date">{{ t('sales.invoices.issue_date') }}</label>
                    <input id="credit-date" v-model="issueDate" type="date" required class="rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'issue_date') !== null || undefined">

                    <label for="credit-reference">{{ t('documents.reference') }}</label>
                    <input id="credit-reference" v-model="reference" maxlength="255" class="rounded border border-slate-300 px-2 py-1">
                    <template v-if="foreign">
                        <label for="credit-fx">{{ t('documents.fx_rate') }}</label>
                        <input id="credit-fx" v-model="fxRate" inputmode="decimal" :placeholder="invoice?.fx_rate ?? ''" class="rounded border border-slate-300 px-2 py-1 text-right tabular">
                    </template>
                </div>

                <p v-if="invoice !== null" class="text-slate-600">{{ t('sales.credit_notes.limit_hint', { number: invoice.number ?? '', total: invoice.total.formatted }) }}</p>

                <LineItemsGrid
                    v-model="editor.lines.value"
                    :currency="currency"
                    :accounts="accountOptions"
                    :tax-rates="taxRates"
                    :amounts="editor.calculation.value.lines.map((line) => line.lineTotal)"
                    :account-label="t('sales.editor.income_account')"
                    :show-issues="attempted"
                    :disabled="draft.saving.value"
                />

                <div class="grid gap-3 md:grid-cols-[1fr_22rem]">
                    <label class="block">
                        <span class="text-slate-600">{{ t('documents.notes') }}</span>
                        <textarea v-model="notes" rows="4" maxlength="5000" class="mt-0.5 w-full rounded border border-slate-300 px-2 py-1" />
                    </label>
                    <TotalsPanel
                        v-model:discount="editor.discount.value"
                        :calculation="editor.calculation.value"
                        :currency="currency"
                        :tax-rates="taxRates"
                        discount-editable
                        :discount-unparsable="editor.discountMinor.value === null"
                        :disabled="draft.saving.value"
                    />
                </div>

                <div class="flex items-center justify-between gap-3">
                    <p class="text-slate-600" aria-live="polite">{{ attempted ? (blockedReason ?? '') : '' }}</p>
                    <div class="flex gap-2">
                        <RouterLink
                            :to="draftId === null ? { name: 'credit-notes' } : { name: 'credit-note', params: { id: draftId } }"
                            class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100"
                        >
                            {{ t('common.cancel') }}
                        </RouterLink>
                        <button type="submit" class="rounded border border-blue-700 px-3 py-1 font-medium text-blue-800 hover:bg-blue-50 disabled:opacity-50" :disabled="draft.saving.value">
                            {{ draft.saving.value ? t('common.saving') : t('documents.editor.save_draft') }}
                        </button>
                        <button type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800 disabled:opacity-50" :disabled="draft.saving.value" @click="onSaveAndIssue">
                            {{ t('sales.editor.save_and_issue') }}
                        </button>
                    </div>
                </div>
            </form>

            <aside class="xl:sticky xl:top-0">
                <DocumentPreview :model="preview" />
            </aside>
        </div>

        <ConfirmDialog
            :open="confirmIssue"
            :title="t('sales.credit_notes.issue_title')"
            :message="t('sales.credit_notes.issue_message', { total: formatMoney(editor.calculation.value.total, currency), customer: customer?.name ?? '' })"
            :confirm-label="t('sales.actions.issue')"
            :busy="draft.saving.value"
            @confirm="issue"
            @cancel="confirmIssue = false"
        >
            <label v-if="invoice !== null" class="flex items-center gap-2">
                <input v-model="applyToInvoice" type="checkbox">
                {{ t('sales.credit_notes.apply_to', { number: invoice.number ?? '' }) }}
            </label>
        </ConfirmDialog>
    </section>
</template>
