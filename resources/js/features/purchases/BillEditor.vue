<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAccountsStore } from '@/features/accounts/store';
import { useSessionStore } from '@/features/auth/store';
import LineItemsGrid from '@/features/documents/LineItemsGrid.vue';
import { blankLine, fromDocumentLines } from '@/features/documents/lines';
import TotalsPanel from '@/features/documents/TotalsPanel.vue';
import type { TaxOption } from '@/features/documents/types';
import { useDraftForm } from '@/features/documents/useDraftForm';
import { useLineEditor } from '@/features/documents/useLineEditor';
import { useSettingsStore } from '@/features/settings/store';
import { t } from '@/i18n';
import { addDays, todayIn } from '@/lib/dates';
import { errorMessage, fieldError } from '@/lib/errors';
import { formatMoney, toInput } from '@/lib/money';
import Combobox from '@/ui/Combobox.vue';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import { billsApi } from './api';
import { usePurchasesStore } from './store';
import type { BillPayload } from './types';

/**
 * A bill (FR-4.1): mirrors the invoice editor. Approving posts Dr each
 * line's expense account and tax recoverable, Cr payable, and waits for the
 * server. Receipts are attached on the bill once it is saved.
 */
const props = defineProps<{ id: number | null }>();

const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const accounts = useAccountsStore();
const settings = useSettingsStore();
const purchases = usePurchasesStore();

const base = computed(() => session.activeTenant?.base_currency ?? 'USD');
const timezone = computed(() => session.activeTenant?.timezone ?? 'UTC');

const vendorId = ref<number | null>(null);
const billDate = ref(todayIn(timezone.value));
const dueDate = ref('');
const dueTouched = ref(false);
const vendorReference = ref('');
const notes = ref('');
const fxRate = ref('');
const draftId = ref<number | null>(props.id);

const loading = ref(true);
const attempted = ref(false);
const error = ref<unknown>(null);
const confirmApprove = ref(false);

const vendor = computed(() => purchases.pickerVendors.find((candidate) => candidate.id === vendorId.value) ?? null);
const currency = computed(() => vendor.value?.currency ?? base.value);
const foreign = computed(() => currency.value !== base.value);
const taxRates = computed<TaxOption[]>(() => settings.activeTaxRates.map(({ id, name, rate }) => ({ id, name, rate })));
const editor = useLineEditor(currency, taxRates);

/** Expense accounts first, then assets (equipment), then the rest. */
const accountOptions = computed(() => {
    const order: Record<string, number> = { expense: 0, asset: 1 };
    const rank = (id: number): number => order[accounts.byId.get(id)?.type ?? ''] ?? 2;

    return [...accounts.postingOptions].sort((a, b) => rank(a.id) - rank(b.id));
});

const draft = useDraftForm(
    () => ({ v: vendorId.value, b: billDate.value, d: dueDate.value, r: vendorReference.value, n: notes.value, f: fxRate.value, ...editor.snapshot.value }),
    () => onSave(),
);

onMounted(async () => {
    try {
        await Promise.all([accounts.ensureLoaded(), settings.ensureReference(), purchases.ensurePicker(), settings.loadExchangeRates()]);
        if (props.id !== null) {
            const bill = await billsApi.get(props.id);
            if (bill.status !== 'draft') {
                await router.replace({ name: 'bill', params: { id: bill.id } });
                return;
            }
            vendorId.value = bill.vendor?.id ?? null;
            billDate.value = bill.bill_date;
            dueDate.value = bill.due_date;
            dueTouched.value = true;
            vendorReference.value = bill.vendor_reference ?? '';
            notes.value = bill.notes ?? '';
            fxRate.value = bill.currency === base.value ? '' : bill.fx_rate;
            editor.discount.value = bill.discount.amount === 0 ? '' : toInput(bill.discount.amount, bill.currency);
            editor.lines.value = fromDocumentLines(bill.lines ?? [], bill.currency);
        } else {
            const preset = Number(route.query.vendor);
            vendorId.value = Number.isInteger(preset) && preset > 0 ? preset : null;
            dueDate.value = addDays(billDate.value, vendor.value?.payment_terms_days ?? 30);
            editor.lines.value = [blankLine()];
        }
    } catch (caught) {
        error.value = caught;
    } finally {
        loading.value = false;
        draft.markSaved();
    }
});

watch([vendorId, billDate], () => {
    if (!dueTouched.value && billDate.value !== '') {
        dueDate.value = addDays(billDate.value, vendor.value?.payment_terms_days ?? 30);
    }
});

const recordedRate = computed(() => (foreign.value ? settings.rateOn(currency.value, billDate.value) : null));

const blockedReason = computed(() => {
    if (vendorId.value === null) {
        return t('purchases.editor.needs_vendor');
    }
    if (billDate.value === '') {
        return t('sales.editor.needs_date');
    }
    if (foreign.value && fxRate.value.trim() === '' && recordedRate.value === null) {
        return t('errors.code.exchange_rate_missing');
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

function payload(): BillPayload {
    return {
        vendor_id: vendorId.value ?? 0,
        bill_date: billDate.value,
        due_date: dueDate.value || null,
        vendor_reference: vendorReference.value.trim() || null,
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
        const bill =
            draftId.value === null
                ? await billsApi.create(payload(), { idempotencyKey: draft.saveKey() })
                : await billsApi.update(draftId.value, payload(), { idempotencyKey: draft.saveKey() });
        draftId.value = bill.id;
        draft.markSaved();

        return bill.id;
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
        await router.push({ name: 'bill', params: { id } });
    }
}

function onSaveAndApprove(): void {
    attempted.value = true;
    if (blockedReason.value === null) {
        confirmApprove.value = true;
    }
}

async function approve(): Promise<void> {
    const id = await saveDraft();
    if (id === null) {
        confirmApprove.value = false;
        return;
    }
    draft.saving.value = true;
    try {
        await billsApi.approve(id, { idempotencyKey: draft.postKey() });
        draft.renewPostKey();
        confirmApprove.value = false;
        await router.push({ name: 'bill', params: { id } });
    } catch (caught) {
        error.value = caught;
        confirmApprove.value = false;
    } finally {
        draft.saving.value = false;
    }
}
</script>

<template>
    <section class="max-w-6xl space-y-3" @keydown="draft.onKeydown">
        <header class="flex items-center justify-between gap-3">
            <div>
                <RouterLink :to="{ name: 'bills' }" class="text-blue-800 hover:underline">{{ t('purchases.bills.title') }}</RouterLink>
                <h1 class="text-lg font-semibold">{{ id === null ? t('purchases.editor.new_bill') : t('purchases.editor.edit_bill') }}</h1>
            </div>
            <span v-if="draft.dirty.value" class="text-slate-500">{{ t('common.unsaved') }}</span>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>
        <div v-if="loading" class="h-96 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <form v-else class="space-y-3" novalidate @submit.prevent="onSave">
            <div class="grid max-w-4xl grid-cols-[8rem_1fr_7rem_10rem] items-center gap-x-3 gap-y-2 rounded border border-slate-200 bg-white p-3">
                <label for="bill-vendor">{{ t('purchases.vendor') }}</label>
                <div class="rounded border border-slate-300">
                    <Combobox v-model="vendorId" input-id="bill-vendor" :label="t('purchases.vendor')" :options="purchases.vendorOptions" :invalid="attempted && vendorId === null" />
                </div>
                <span class="text-slate-600">{{ t('documents.currency') }}</span>
                <span class="font-mono">{{ currency }}</span>

                <label for="bill-date">{{ t('purchases.bills.bill_date') }}</label>
                <input id="bill-date" v-model="billDate" type="date" required class="w-44 rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'bill_date') !== null || undefined">
                <label for="bill-due">{{ t('purchases.bills.due_date') }}</label>
                <input id="bill-due" v-model="dueDate" type="date" class="rounded border border-slate-300 px-2 py-1" @input="dueTouched = true">

                <label for="bill-reference">{{ t('purchases.bills.vendor_reference') }}</label>
                <input id="bill-reference" v-model="vendorReference" maxlength="255" :placeholder="t('purchases.editor.vendor_reference_placeholder')" class="rounded border border-slate-300 px-2 py-1">
                <template v-if="foreign">
                    <label for="bill-fx">{{ t('documents.fx_rate') }}</label>
                    <input id="bill-fx" v-model="fxRate" inputmode="decimal" :placeholder="recordedRate?.rate ?? ''" class="rounded border border-slate-300 px-2 py-1 text-right tabular">
                    <p class="col-span-4 text-right text-xs text-slate-500">
                        {{ recordedRate !== null ? t('documents.fx_recorded', { currency, rate: recordedRate.rate, base, date: recordedRate.rate_date }) : t('documents.fx_none', { currency }) }}
                    </p>
                </template>
            </div>

            <LineItemsGrid
                v-model="editor.lines.value"
                :currency="currency"
                :accounts="accountOptions"
                :tax-rates="taxRates"
                :amounts="editor.calculation.value.lines.map((line) => line.lineTotal)"
                :account-label="t('purchases.editor.expense_account')"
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
                <p class="text-slate-600" aria-live="polite">{{ attempted ? (blockedReason ?? '') : t('purchases.editor.receipt_hint') }}</p>
                <div class="flex gap-2">
                    <RouterLink :to="draftId === null ? { name: 'bills' } : { name: 'bill', params: { id: draftId } }" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">
                        {{ t('common.cancel') }}
                    </RouterLink>
                    <button type="submit" class="rounded border border-blue-700 px-3 py-1 font-medium text-blue-800 hover:bg-blue-50 disabled:opacity-50" :disabled="draft.saving.value">
                        {{ draft.saving.value ? t('common.saving') : t('documents.editor.save_draft') }}
                    </button>
                    <button type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800 disabled:opacity-50" :disabled="draft.saving.value" @click="onSaveAndApprove">
                        {{ t('purchases.editor.save_and_approve') }}
                    </button>
                </div>
            </div>
        </form>

        <ConfirmDialog
            :open="confirmApprove"
            :title="t('purchases.editor.approve_title')"
            :message="t('purchases.editor.approve_message', { total: formatMoney(editor.calculation.value.total, currency), vendor: vendor?.name ?? '' })"
            :confirm-label="t('purchases.actions.approve')"
            :busy="draft.saving.value"
            @confirm="approve"
            @cancel="confirmApprove = false"
        />
    </section>
</template>
