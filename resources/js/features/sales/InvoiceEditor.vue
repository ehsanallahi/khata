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
import { addDays, todayIn } from '@/lib/dates';
import { errorMessage, fieldError } from '@/lib/errors';
import { formatMoney, toInput } from '@/lib/money';
import Combobox from '@/ui/Combobox.vue';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import { invoicesApi } from './api';
import { useSalesStore } from './store';
import { ADDRESS_FIELDS, type InvoicePayload } from './types';

/**
 * The invoice editor (SRS §8, FR-3.1): line items with inline tax, a totals
 * panel that recalculates on every keystroke with the server's arithmetic,
 * and a preview pane laid out like the PDF.
 *
 * Save keeps a draft. "Save and issue" saves, confirms, then issues: the
 * invoice is numbered and posted, waiting for the server, and from then on
 * can only be voided or credited. Ctrl+S saves; leaving with unsaved
 * changes asks first.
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
const issueDate = ref(todayIn(timezone.value));
const dueDate = ref('');
const dueTouched = ref(false);
const reference = ref('');
const notes = ref('');
const fxRate = ref('');
const draftId = ref<number | null>(props.id);
const number = ref<string | null>(null);

const loading = ref(true);
const attempted = ref(false);
const error = ref<unknown>(null);
const confirmIssue = ref(false);
const showPreview = ref(window.localStorage.getItem('khata.invoice-preview') !== 'off');
watch(showPreview, (on) => window.localStorage.setItem('khata.invoice-preview', on ? 'on' : 'off'));

const customer = computed(() => sales.pickerCustomers.find((candidate) => candidate.id === customerId.value) ?? null);
const currency = computed(() => customer.value?.currency ?? base.value);
const foreign = computed(() => currency.value !== base.value);
const taxRates = computed<TaxOption[]>(() => settings.activeTaxRates.map(({ id, name, rate }) => ({ id, name, rate })));

const editor = useLineEditor(currency, taxRates);

/** Income accounts first: the usual home of an invoice line. */
const accountOptions = computed(() => {
    const income = accounts.postingOptions.filter((option) => accounts.byId.get(option.id)?.type === 'income');
    const rest = accounts.postingOptions.filter((option) => accounts.byId.get(option.id)?.type !== 'income');

    return [...income, ...rest];
});
const defaultAccount = computed(() => accountOptions.value.find((option) => accounts.byId.get(option.id)?.type === 'income')?.id ?? null);

const draft = useDraftForm(
    () => ({ c: customerId.value, i: issueDate.value, d: dueDate.value, r: reference.value, n: notes.value, f: fxRate.value, ...editor.snapshot.value }),
    () => onSave(),
);

onMounted(async () => {
    try {
        await Promise.all([accounts.ensureLoaded(), settings.ensureReference(), sales.ensurePicker(), settings.loadExchangeRates()]);
        if (props.id !== null) {
            const invoice = await invoicesApi.get(props.id);
            if (invoice.status !== 'draft') {
                await router.replace({ name: 'invoice', params: { id: invoice.id } });
                return;
            }
            customerId.value = invoice.customer?.id ?? null;
            issueDate.value = invoice.issue_date;
            dueDate.value = invoice.due_date;
            dueTouched.value = true;
            reference.value = invoice.reference ?? '';
            notes.value = invoice.notes ?? '';
            fxRate.value = invoice.currency === base.value ? '' : invoice.fx_rate;
            editor.discount.value = invoice.discount.amount === 0 ? '' : toInput(invoice.discount.amount, invoice.currency);
            editor.lines.value = fromDocumentLines(invoice.lines ?? [], invoice.currency);
            number.value = invoice.number;
        } else {
            const preset = Number(route.query.customer);
            customerId.value = Number.isInteger(preset) && preset > 0 ? preset : null;
            // Set here, not by the watcher below: that runs after markSaved()
            // and would make a fresh form look edited.
            dueDate.value = addDays(issueDate.value, customer.value?.payment_terms_days ?? 30);
            editor.lines.value = [blankLine({ accountId: defaultAccount.value })];
        }
    } catch (caught) {
        error.value = caught;
    } finally {
        loading.value = false;
        draft.markSaved();
    }
});

// The due date follows the issue date and the customer's terms until typed.
watch([customerId, issueDate], () => {
    if (!dueTouched.value && issueDate.value !== '') {
        dueDate.value = addDays(issueDate.value, customer.value?.payment_terms_days ?? 30);
    }
});

/** The rate the server will use when none is typed: the latest on or before the issue date. */
const recordedRate = computed(() => (foreign.value ? settings.rateOn(currency.value, issueDate.value) : null));

const headerProblem = computed<string | null>(() => {
    if (customerId.value === null) {
        return t('sales.editor.needs_customer');
    }
    if (issueDate.value === '') {
        return t('sales.editor.needs_date');
    }
    if (foreign.value && fxRate.value.trim() === '' && recordedRate.value === null) {
        return t('errors.code.exchange_rate_missing');
    }

    return null;
});

const blockedReason = computed(() => {
    if (headerProblem.value !== null) {
        return headerProblem.value;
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

function payload(): InvoicePayload {
    return {
        customer_id: customerId.value ?? 0,
        issue_date: issueDate.value,
        due_date: dueDate.value || null,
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
        const invoice =
            draftId.value === null
                ? await invoicesApi.create(payload(), { idempotencyKey: draft.saveKey() })
                : await invoicesApi.update(draftId.value, payload(), { idempotencyKey: draft.saveKey() });
        draftId.value = invoice.id;
        draft.markSaved();

        return invoice.id;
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
        await router.push({ name: 'invoice', params: { id } });
    }
}

function onSaveAndIssue(): void {
    attempted.value = true;
    if (blockedReason.value === null) {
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
        await invoicesApi.issue(id, { idempotencyKey: draft.postKey() });
        draft.renewPostKey();
        confirmIssue.value = false;
        await router.push({ name: 'invoice', params: { id } });
    } catch (caught) {
        // The draft is saved; stay with the error (closed period, missing rate…).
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
        title: t('sales.invoices.document_title'),
        stamp: 'draft',
        number: number.value,
        numberLabel: t('sales.invoices.number_label'),
        dates: [
            { label: t('sales.invoices.issue_date'), value: issueDate.value },
            { label: t('sales.invoices.due_date'), value: dueDate.value },
        ],
        reference: reference.value.trim() || null,
        tenantName: session.activeTenant?.name ?? '',
        partyLabel: t('sales.invoices.bill_to'),
        party:
            customer.value === null
                ? null
                : {
                      name: customer.value.name,
                      lines: ADDRESS_FIELDS.map((field) => address?.[field] ?? '').filter((line) => line !== ''),
                      email: customer.value.email,
                  },
        currency: currency.value,
        lines: editor.previewLines.value,
        subtotal: calc.subtotal,
        discount: calc.discount,
        tax: calc.tax,
        total: calc.total,
        fxNote: foreign.value
            ? t('documents.preview.fx_note', { currency: currency.value, rate: fxRate.value.trim() || (recordedRate.value?.rate ?? '?'), base: base.value })
            : null,
        notes: notes.value.trim() || null,
    };
});

const issueMessage = computed(() =>
    t('sales.editor.issue_message', {
        total: formatMoney(editor.calculation.value.total, currency.value),
        customer: customer.value?.name ?? '',
        date: issueDate.value,
    }),
);
</script>

<template>
    <section class="space-y-3" @keydown="draft.onKeydown">
        <header class="flex items-center justify-between gap-3">
            <div>
                <RouterLink :to="{ name: 'invoices' }" class="text-blue-800 hover:underline">{{ t('sales.invoices.title') }}</RouterLink>
                <h1 class="text-lg font-semibold">{{ id === null ? t('sales.editor.new_invoice') : t('sales.editor.edit_invoice') }}</h1>
            </div>
            <div class="flex items-center gap-3">
                <span v-if="draft.dirty.value" class="text-slate-500">{{ t('common.unsaved') }}</span>
                <label class="flex items-center gap-1.5"><input v-model="showPreview" type="checkbox"> {{ t('documents.editor.show_preview') }}</label>
            </div>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <div v-if="loading" class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_32rem]" aria-hidden="true">
            <div class="h-96 animate-pulse rounded border border-slate-200 bg-white" />
            <div class="hidden h-96 animate-pulse rounded border border-slate-200 bg-white xl:block" />
        </div>

        <div v-else class="grid items-start gap-4" :class="showPreview ? 'xl:grid-cols-[minmax(0,1fr)_32rem]' : ''">
            <form class="space-y-3" novalidate @submit.prevent="onSave">
                <div class="grid max-w-4xl grid-cols-[7rem_1fr_7rem_10rem] items-center gap-x-3 gap-y-2 rounded border border-slate-200 bg-white p-3">
                    <label for="invoice-customer">{{ t('sales.customer') }}</label>
                    <div class="rounded border border-slate-300" :class="attempted && customerId === null ? 'border-red-500' : ''">
                        <Combobox
                            v-model="customerId"
                            input-id="invoice-customer"
                            :label="t('sales.customer')"
                            :placeholder="t('sales.editor.customer_placeholder')"
                            :options="sales.customerOptions"
                            :invalid="attempted && customerId === null"
                        />
                    </div>
                    <span class="text-slate-600">{{ t('documents.currency') }}</span>
                    <span class="font-mono">{{ currency }}</span>

                    <label for="invoice-issue">{{ t('sales.invoices.issue_date') }}</label>
                    <input id="invoice-issue" v-model="issueDate" type="date" required class="w-44 rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'issue_date') !== null || undefined">
                    <label for="invoice-due">{{ t('sales.invoices.due_date') }}</label>
                    <input id="invoice-due" v-model="dueDate" type="date" class="rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'due_date') !== null || undefined" @input="dueTouched = true">

                    <label for="invoice-reference">{{ t('documents.reference') }}</label>
                    <input id="invoice-reference" v-model="reference" maxlength="255" class="rounded border border-slate-300 px-2 py-1">
                    <template v-if="foreign">
                        <label for="invoice-fx">{{ t('documents.fx_rate') }}</label>
                        <div>
                            <input
                                id="invoice-fx"
                                v-model="fxRate"
                                inputmode="decimal"
                                :placeholder="recordedRate?.rate ?? ''"
                                class="w-full rounded border border-slate-300 px-2 py-1 text-right tabular"
                                :aria-invalid="fieldError(error, 'fx_rate') !== null || undefined"
                                aria-describedby="invoice-fx-hint"
                            >
                        </div>
                        <p id="invoice-fx-hint" class="col-span-4 text-right text-xs text-slate-500">
                            {{ recordedRate !== null
                                ? t('documents.fx_recorded', { currency, rate: recordedRate.rate, base, date: recordedRate.rate_date })
                                : t('documents.fx_none', { currency }) }}
                        </p>
                    </template>
                </div>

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
                        <textarea v-model="notes" rows="4" maxlength="5000" :placeholder="t('sales.editor.notes_placeholder')" class="mt-0.5 w-full rounded border border-slate-300 px-2 py-1" />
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
                            :to="draftId === null ? { name: 'invoices' } : { name: 'invoice', params: { id: draftId } }"
                            class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100"
                        >
                            {{ t('common.cancel') }}
                        </RouterLink>
                        <button
                            type="submit"
                            class="rounded border border-blue-700 px-3 py-1 font-medium text-blue-800 hover:bg-blue-50 disabled:opacity-50"
                            :disabled="draft.saving.value"
                            :title="t('journal.editor.save_hint')"
                        >
                            {{ draft.saving.value ? t('common.saving') : t('documents.editor.save_draft') }}
                        </button>
                        <button
                            type="button"
                            class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800 disabled:opacity-50"
                            :disabled="draft.saving.value"
                            @click="onSaveAndIssue"
                        >
                            {{ t('sales.editor.save_and_issue') }}
                        </button>
                    </div>
                </div>
            </form>

            <aside v-if="showPreview" class="xl:sticky xl:top-0">
                <DocumentPreview :model="preview" />
            </aside>
        </div>

        <ConfirmDialog
            :open="confirmIssue"
            :title="t('sales.editor.issue_title')"
            :message="issueMessage"
            :confirm-label="t('sales.actions.issue')"
            :busy="draft.saving.value"
            @confirm="issue"
            @cancel="confirmIssue = false"
        />
    </section>
</template>
