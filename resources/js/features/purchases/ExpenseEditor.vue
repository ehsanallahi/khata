<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useAccountsStore } from '@/features/accounts/store';
import { useSessionStore } from '@/features/auth/store';
import LineItemsGrid from '@/features/documents/LineItemsGrid.vue';
import { blankLine } from '@/features/documents/lines';
import TotalsPanel from '@/features/documents/TotalsPanel.vue';
import type { TaxOption } from '@/features/documents/types';
import { useDraftForm } from '@/features/documents/useDraftForm';
import { useLineEditor } from '@/features/documents/useLineEditor';
import { useSettingsStore } from '@/features/settings/store';
import { t } from '@/i18n';
import { todayIn } from '@/lib/dates';
import { errorMessage, fieldError } from '@/lib/errors';
import { formatMoney } from '@/lib/money';
import Combobox from '@/ui/Combobox.vue';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import { expensesApi } from './api';
import { usePurchasesStore } from './store';

/**
 * Record an expense (FR-4.2): a simplified bill paid on the spot from a bank
 * or cash account, posted in one step. There is no draft, so recording
 * confirms first. The receipt is attached on the next screen.
 */
const router = useRouter();
const session = useSessionStore();
const accounts = useAccountsStore();
const settings = useSettingsStore();
const purchases = usePurchasesStore();

const base = computed(() => session.activeTenant?.base_currency ?? 'USD');
const vendorId = ref<number | null>(null);
const bankId = ref<number | null>(null);
const expenseDate = ref(todayIn(session.activeTenant?.timezone ?? 'UTC'));
const reference = ref('');
const notes = ref('');
const fxRate = ref('');

const loading = ref(true);
const attempted = ref(false);
const error = ref<unknown>(null);
const confirming = ref(false);
const recorded = ref(false);

const vendor = computed(() => purchases.pickerVendors.find((candidate) => candidate.id === vendorId.value) ?? null);
const currency = computed(() => vendor.value?.currency ?? base.value);
const foreign = computed(() => currency.value !== base.value);
const banks = computed(() => settings.activeBankAccounts.filter((bank) => bank.currency === currency.value));
const bank = computed(() => banks.value.find((candidate) => candidate.id === bankId.value) ?? null);
const taxRates = computed<TaxOption[]>(() => settings.activeTaxRates.map(({ id, name, rate }) => ({ id, name, rate })));
const editor = useLineEditor(currency, taxRates, false);

const accountOptions = computed(() => {
    const expense = accounts.postingOptions.filter((option) => accounts.byId.get(option.id)?.type === 'expense');

    return [...expense, ...accounts.postingOptions.filter((option) => accounts.byId.get(option.id)?.type !== 'expense')];
});

// Recording posts, so there is no draft to protect after it succeeds.
const draft = useDraftForm(
    () => (recorded.value ? null : { v: vendorId.value, b: bankId.value, d: expenseDate.value, r: reference.value, n: notes.value, f: fxRate.value, ...editor.snapshot.value }),
    () => onRecord(),
);

onMounted(async () => {
    try {
        await Promise.all([accounts.ensureLoaded(), settings.ensureReference(), purchases.ensurePicker(), settings.loadExchangeRates()]);
        editor.lines.value = [blankLine()];
        bankId.value = banks.value[0]?.id ?? null;
    } catch (caught) {
        error.value = caught;
    } finally {
        loading.value = false;
        draft.markSaved();
    }
});

watch(banks, (options) => {
    if (!options.some((candidate) => candidate.id === bankId.value)) {
        bankId.value = options[0]?.id ?? null;
    }
});

const recordedRate = computed(() => (foreign.value ? settings.rateOn(currency.value, expenseDate.value) : null));

const blockedReason = computed(() => {
    if (bankId.value === null) {
        return t('payments.dialog.no_bank', { currency: currency.value });
    }
    if (expenseDate.value === '') {
        return t('sales.editor.needs_date');
    }
    if (foreign.value && fxRate.value.trim() === '' && recordedRate.value === null) {
        return t('errors.code.exchange_rate_missing');
    }
    switch (editor.blocker.value) {
        case 'lines':
            return t('documents.editor.needs_lines');
        case 'total':
            return t('errors.code.document_total_zero');
        default:
            return null;
    }
});

function onRecord(): void {
    attempted.value = true;
    if (blockedReason.value === null) {
        confirming.value = true;
    }
}

async function record(): Promise<void> {
    draft.saving.value = true;
    error.value = null;
    try {
        const expense = await expensesApi.record(
            {
                bank_account_id: bankId.value ?? 0,
                vendor_id: vendorId.value,
                expense_date: expenseDate.value,
                reference: reference.value.trim() || null,
                fx_rate: foreign.value && fxRate.value.trim() !== '' ? fxRate.value.trim() : null,
                notes: notes.value.trim() || null,
                lines: editor.payloadLines(),
            },
            { idempotencyKey: draft.postKey() },
        );
        recorded.value = true;
        draft.markSaved();
        confirming.value = false;
        await router.push({ name: 'expense', params: { id: expense.id } });
    } catch (caught) {
        error.value = caught;
        confirming.value = false;
    } finally {
        draft.saving.value = false;
    }
}
</script>

<template>
    <section class="max-w-6xl space-y-3" @keydown="draft.onKeydown">
        <header>
            <RouterLink :to="{ name: 'expenses' }" class="text-blue-800 hover:underline">{{ t('purchases.expenses.title') }}</RouterLink>
            <h1 class="text-lg font-semibold">{{ t('purchases.expenses.new') }}</h1>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>
        <div v-if="loading" class="h-80 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <form v-else class="space-y-3" novalidate @submit.prevent="onRecord">
            <div class="grid max-w-4xl grid-cols-[8rem_1fr_7rem_12rem] items-center gap-x-3 gap-y-2 rounded border border-slate-200 bg-white p-3">
                <label for="expense-vendor">{{ t('purchases.vendor') }}</label>
                <div class="rounded border border-slate-300">
                    <Combobox v-model="vendorId" input-id="expense-vendor" :label="t('purchases.vendor')" :placeholder="t('purchases.expenses.no_vendor')" :options="purchases.vendorOptions" />
                </div>
                <label for="expense-date">{{ t('purchases.expenses.date') }}</label>
                <input id="expense-date" v-model="expenseDate" type="date" required class="rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'expense_date') !== null || undefined">

                <label for="expense-bank">{{ t('purchases.expenses.paid_from') }}</label>
                <select id="expense-bank" v-model="bankId" class="rounded border border-slate-300 px-2 py-1" :aria-invalid="(attempted && bankId === null) || undefined">
                    <option v-for="candidate in banks" :key="candidate.id" :value="candidate.id">{{ candidate.name }}</option>
                </select>
                <span class="text-slate-600">{{ t('documents.currency') }}</span>
                <span class="font-mono">{{ currency }}</span>

                <label for="expense-reference">{{ t('documents.reference') }}</label>
                <input id="expense-reference" v-model="reference" maxlength="255" class="rounded border border-slate-300 px-2 py-1">
                <template v-if="foreign">
                    <label for="expense-fx">{{ t('documents.fx_rate') }}</label>
                    <input id="expense-fx" v-model="fxRate" inputmode="decimal" :placeholder="recordedRate?.rate ?? ''" class="rounded border border-slate-300 px-2 py-1 text-right tabular">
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
                    <textarea v-model="notes" rows="3" maxlength="5000" class="mt-0.5 w-full rounded border border-slate-300 px-2 py-1" />
                </label>
                <TotalsPanel :calculation="editor.calculation.value" :currency="currency" :tax-rates="taxRates" />
            </div>

            <div class="flex items-center justify-between gap-3">
                <p class="text-slate-600" aria-live="polite">{{ attempted ? (blockedReason ?? '') : t('purchases.expenses.receipt_hint') }}</p>
                <div class="flex gap-2">
                    <RouterLink :to="{ name: 'expenses' }" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.cancel') }}</RouterLink>
                    <button type="submit" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800 disabled:opacity-50" :disabled="draft.saving.value">
                        {{ t('purchases.expenses.record') }}
                    </button>
                </div>
            </div>
        </form>

        <ConfirmDialog
            :open="confirming"
            :title="t('purchases.expenses.confirm_title')"
            :message="t('purchases.expenses.confirm_message', { total: formatMoney(editor.calculation.value.total, currency), bank: bank?.name ?? '', date: expenseDate })"
            :confirm-label="t('purchases.expenses.record')"
            :busy="draft.saving.value"
            @confirm="record"
            @cancel="confirming = false"
        />
    </section>
</template>
