<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import { usePurchasesStore } from '@/features/purchases/store';
import { useSalesStore } from '@/features/sales/store';
import { useSettingsStore } from '@/features/settings/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { todayIn } from '@/lib/dates';
import { errorMessage, fieldError } from '@/lib/errors';
import { formatMoney, parseAmount, toInput } from '@/lib/money';
import Combobox from '@/ui/Combobox.vue';
import FormDialog from '@/ui/FormDialog.vue';
import { applyOldestFirst, checkAllocations, toAllocationPayload, type AllocationRow, type OpenDocument } from './allocation';
import { paymentsApi } from './api';
import OpenDocumentsTable from './OpenDocumentsTable.vue';
import { PAYMENT_METHODS, type Payment, type PaymentDirection, type PaymentMethod } from './types';

/**
 * Record a payment received or made (FR-5.1, FR-5.2), applied across the
 * party's open invoices or bills in the same request: the server posts it,
 * allocates it and realises any FX difference in one transaction. Whatever
 * is not applied stays on the party as credit.
 *
 * The bank account may be in another currency than the party (FR-5.3): the
 * form then asks what reached the bank, and the server posts the conversion
 * difference as realised FX.
 *
 * Posting waits for the server (SRS §8 Behaviour). The Idempotency-Key is
 * kept across retries of the same form, so a double submit records once.
 */
const props = withDefaults(
    defineProps<{
        open: boolean;
        direction: PaymentDirection;
        partyId?: number | null;
        /** Pre-apply to this document with its open amount (from an invoice or bill). */
        documentId?: number | null;
    }>(),
    { partyId: null, documentId: null },
);

const emit = defineEmits<{ close: []; recorded: [payment: Payment] }>();

const session = useSessionStore();
const settings = useSettingsStore();
const sales = useSalesStore();
const purchases = usePurchasesStore();

const base = computed(() => session.activeTenant?.base_currency ?? 'USD');
const timezone = computed(() => session.activeTenant?.timezone ?? 'UTC');

const form = reactive({
    partyId: null as number | null,
    date: '',
    bankId: null as number | null,
    amount: '',
    method: 'bank_transfer' as PaymentMethod,
    reference: '',
    notes: '',
    fxRate: '',
    bankAmount: '',
    bankFxRate: '',
});
const rows = ref<AllocationRow[]>([]);
const documents = ref<OpenDocument[]>([]);
const loadingDocuments = ref(false);
const amountTouched = ref(false);
const attempted = ref(false);
const saving = ref(false);
const error = ref<unknown>(null);
let key = newIdempotencyKey();
// The dialog's opening load (pickers, then the party's open documents). A
// submit during it waits for it, rather than failing on an amount that has not
// been filled in yet.
let opening: Promise<void> = Promise.resolve();

const received = computed(() => props.direction === 'received');
const partyOptions = computed(() => (received.value ? sales.customerOptions : purchases.vendorOptions));
const party = computed(() => {
    const list = received.value ? sales.pickerCustomers : purchases.pickerVendors;

    return list.find((candidate) => candidate.id === form.partyId) ?? null;
});
const currency = computed(() => party.value?.currency ?? base.value);
const foreign = computed(() => currency.value !== base.value);
// Accounts in the party's currency first; any other currency is a cross-currency payment.
const banks = computed(() => [
    ...settings.activeBankAccounts.filter((bank) => bank.currency === currency.value),
    ...settings.activeBankAccounts.filter((bank) => bank.currency !== currency.value),
]);
const bankCurrency = computed(() => banks.value.find((bank) => bank.id === form.bankId)?.currency ?? currency.value);
const crossCurrency = computed(() => bankCurrency.value !== currency.value);
const bankForeign = computed(() => crossCurrency.value && bankCurrency.value !== base.value);

watch(
    () => props.open,
    async (open) => {
        if (!open) {
            return;
        }
        form.partyId = props.partyId;
        form.date = todayIn(timezone.value);
        form.amount = '';
        form.method = 'bank_transfer';
        form.reference = '';
        form.notes = '';
        form.fxRate = '';
        form.bankAmount = '';
        form.bankFxRate = '';
        rows.value = [];
        documents.value = [];
        amountTouched.value = false;
        attempted.value = false;
        error.value = null;
        key = newIdempotencyKey();
        opening = (async () => {
            await Promise.all([settings.ensureReference(), received.value ? sales.ensurePicker() : purchases.ensurePicker()]);
            await loadDocuments();
        })();
        await opening;
    },
);

watch(
    () => form.partyId,
    (next, previous) => {
        if (props.open && next !== previous) {
            void loadDocuments();
        }
    },
);

// A new party starts on its own currency's bank account, when there is one.
watch(
    currency,
    () => {
        const options = banks.value;
        const current = options.find((bank) => bank.id === form.bankId);
        if (current === undefined || current.currency !== currency.value) {
            form.bankId = options[0]?.id ?? null;
        }
    },
    { immediate: true },
);
watch(banks, (options) => {
    if (!options.some((bank) => bank.id === form.bankId)) {
        form.bankId = options[0]?.id ?? null;
    }
});

async function loadDocuments(): Promise<void> {
    const partyId = form.partyId;
    rows.value = [];
    documents.value = [];
    if (partyId === null) {
        return;
    }
    loadingDocuments.value = true;
    try {
        const open = await paymentsApi.openDocuments(props.direction, partyId);
        if (form.partyId !== partyId) {
            return;
        }
        documents.value = open;
        const preset = open.find((document) => document.id === props.documentId);
        if (preset !== undefined) {
            rows.value = [{ documentId: preset.id, amount: toInput(preset.open, currency.value) }];
        }
    } catch (caught) {
        error.value = caught;
    } finally {
        loadingDocuments.value = false;
    }
}

const typedAmount = computed(() => {
    const parsed = parseAmount(form.amount, currency.value);

    return parsed.kind === 'amount' ? parsed.minor : null;
});
const typedBankAmount = computed(() => {
    const parsed = parseAmount(form.bankAmount, bankCurrency.value);

    return parsed.kind === 'amount' ? parsed.minor : null;
});
const check = computed(() => checkAllocations(typedAmount.value, rows.value, documents.value, currency.value));

// Until the amount is typed, it follows what is applied.
watch(
    () => check.value.applied,
    (applied) => {
        if (!amountTouched.value) {
            form.amount = applied === 0n ? '' : toInput(applied, currency.value);
        }
    },
);

function applyOldest(): void {
    const amount = typedAmount.value;
    if (amount === null) {
        return;
    }
    const filled = applyOldestFirst(amount, documents.value);
    rows.value = documents.value.filter((document) => filled.has(document.id)).map((document) => ({
        documentId: document.id,
        amount: toInput(filled.get(document.id) ?? 0n, currency.value),
    }));
}

function onAmountInput(value: string): void {
    form.amount = value;
    amountTouched.value = true;
}

// A changed form is a new payment: a new key. Retrying an unchanged form reuses it.
watch([form, rows], () => {
    key = newIdempotencyKey();
}, { deep: true });

const problem = computed<string | null>(() => {
    if (form.partyId === null) {
        return t(`payments.dialog.needs_${props.direction}_party`);
    }
    if (banks.value.length === 0) {
        return t('payments.dialog.no_bank_any');
    }
    if (typedAmount.value === null || typedAmount.value <= 0n) {
        return t('payments.dialog.needs_amount');
    }
    if (crossCurrency.value && (typedBankAmount.value === null || typedBankAmount.value <= 0n)) {
        return t('payments.dialog.needs_bank_amount', { currency: bankCurrency.value });
    }
    if (check.value.invalidRows.size > 0) {
        return t('payments.dialog.row_too_much');
    }
    if (check.value.overApplied) {
        return t('payments.dialog.over_applied');
    }

    return null;
});

async function submit(): Promise<void> {
    await opening;
    await nextTick(); // let the preset rows fill in the amount
    attempted.value = true;
    if (problem.value !== null || form.partyId === null || form.bankId === null || typedAmount.value === null) {
        return;
    }
    saving.value = true;
    error.value = null;
    try {
        const payment = await paymentsApi.record(
            {
                direction: props.direction,
                party_id: form.partyId,
                payment_date: form.date,
                bank_account_id: form.bankId,
                amount: Number(typedAmount.value),
                fx_rate: foreign.value && form.fxRate.trim() !== '' ? form.fxRate.trim() : null,
                bank_amount: crossCurrency.value && typedBankAmount.value !== null ? Number(typedBankAmount.value) : null,
                bank_fx_rate: bankForeign.value && form.bankFxRate.trim() !== '' ? form.bankFxRate.trim() : null,
                method: form.method,
                reference: form.reference.trim() || null,
                notes: form.notes.trim() || null,
                allocations: toAllocationPayload(rows.value, currency.value),
            },
            { idempotencyKey: key },
        );
        emit('recorded', payment);
    } catch (caught) {
        error.value = caught;
    } finally {
        saving.value = false;
    }
}

const title = computed(() => t(`payments.dialog.title_${props.direction}`));
const money = (amount: bigint): string => formatMoney(amount, currency.value);
</script>

<template>
    <FormDialog
        :open="open"
        :title="title"
        :saving="saving"
        :error="error !== null ? errorMessage(error) : attempted ? problem : null"
        :submit-label="t(`payments.dialog.submit_${direction}`)"
        width="xl"
        @submit="submit"
        @cancel="emit('close')"
    >
        <div class="grid grid-cols-[8rem_1fr_7rem_1fr] items-center gap-x-3 gap-y-2">
            <label for="payment-party">{{ t(`payments.dialog.party_${direction}`) }}</label>
            <div class="col-span-3 rounded border border-slate-300">
                <Combobox v-model="form.partyId" input-id="payment-party" :label="t(`payments.dialog.party_${direction}`)" :options="partyOptions" :disabled="partyId !== null" />
            </div>

            <label for="payment-date">{{ t('payments.date') }}</label>
            <input id="payment-date" v-model="form.date" type="date" required class="rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'payment_date') !== null || undefined">
            <label for="payment-bank">{{ t('payments.bank_account') }}</label>
            <select id="payment-bank" v-model="form.bankId" class="min-w-0 rounded border border-slate-300 px-2 py-1">
                <option v-for="bank in banks" :key="bank.id" :value="bank.id">{{ bank.currency === currency ? bank.name : `${bank.name} (${bank.currency})` }}</option>
            </select>

            <label for="payment-amount">{{ t('payments.amount') }}</label>
            <div class="flex items-center gap-2">
                <input
                    id="payment-amount"
                    :value="form.amount"
                    inputmode="decimal"
                    required
                    class="w-36 rounded border border-slate-300 px-2 py-1 text-right tabular"
                    :aria-invalid="fieldError(error, 'amount') !== null || undefined"
                    @input="onAmountInput(($event.target as HTMLInputElement).value)"
                >
                <span class="font-mono text-slate-500">{{ currency }}</span>
            </div>
            <label for="payment-method">{{ t('payments.method') }}</label>
            <select id="payment-method" v-model="form.method" class="min-w-0 rounded border border-slate-300 px-2 py-1">
                <option v-for="method in PAYMENT_METHODS" :key="method" :value="method">{{ t(`payments.methods.${method}`) }}</option>
            </select>

            <label for="payment-reference">{{ t('payments.reference') }}</label>
            <input id="payment-reference" v-model="form.reference" maxlength="255" class="rounded border border-slate-300 px-2 py-1">
            <template v-if="foreign">
                <label for="payment-fx">{{ t('payments.dialog.fx_rate') }}</label>
                <div>
                    <input id="payment-fx" v-model="form.fxRate" inputmode="decimal" :placeholder="t('payments.dialog.fx_placeholder')" class="w-32 rounded border border-slate-300 px-2 py-1 text-right tabular" :aria-invalid="fieldError(error, 'fx_rate') !== null || undefined">
                    <p class="text-xs text-slate-500">{{ t('payments.dialog.fx_hint', { currency, base }) }}</p>
                </div>
            </template>
            <template v-if="crossCurrency">
                <label for="payment-bank-amount">{{ t('payments.dialog.bank_amount') }}</label>
                <div>
                    <div class="flex items-center gap-2">
                        <input
                            id="payment-bank-amount"
                            v-model="form.bankAmount"
                            inputmode="decimal"
                            required
                            class="w-36 rounded border border-slate-300 px-2 py-1 text-right tabular"
                            :aria-invalid="fieldError(error, 'bank_amount') !== null || undefined"
                        >
                        <span class="font-mono text-slate-500">{{ bankCurrency }}</span>
                    </div>
                    <p class="text-xs text-slate-500">{{ t('payments.dialog.bank_amount_hint', { currency: bankCurrency }) }}</p>
                </div>
                <template v-if="bankForeign">
                    <label for="payment-bank-fx">{{ t('payments.dialog.bank_fx_rate') }}</label>
                    <div>
                        <input id="payment-bank-fx" v-model="form.bankFxRate" inputmode="decimal" :placeholder="t('payments.dialog.fx_placeholder')" class="w-32 rounded border border-slate-300 px-2 py-1 text-right tabular" :aria-invalid="fieldError(error, 'bank_fx_rate') !== null || undefined">
                        <p class="text-xs text-slate-500">{{ t('payments.dialog.fx_hint', { currency: bankCurrency, base }) }}</p>
                    </div>
                </template>
            </template>
        </div>

        <div class="space-y-1.5">
            <div class="flex items-center justify-between">
                <h3 class="font-medium">{{ t(`payments.dialog.apply_${direction}`) }}</h3>
                <button type="button" class="text-blue-800 hover:underline disabled:opacity-50" :disabled="typedAmount === null || documents.length === 0" @click="applyOldest">
                    {{ t('payments.dialog.apply_oldest') }}
                </button>
            </div>
            <div v-if="loadingDocuments" class="h-24 animate-pulse rounded border border-slate-200 bg-slate-50" aria-hidden="true" />
            <OpenDocumentsTable
                v-else
                v-model:rows="rows"
                :documents="documents"
                :currency="currency"
                :invalid-rows="check.invalidRows"
                :kind="direction === 'received' ? 'invoice' : 'bill'"
                :disabled="saving"
            />
            <dl class="flex justify-end gap-6 tabular" aria-live="polite">
                <div class="flex gap-2"><dt class="text-slate-600">{{ t('payments.dialog.applied') }}</dt><dd>{{ money(check.applied) }}</dd></div>
                <div class="flex gap-2">
                    <dt class="text-slate-600">{{ t('payments.dialog.remainder') }}</dt>
                    <dd :class="check.overApplied ? 'font-medium text-red-700' : ''">{{ money(check.remainder) }}</dd>
                </div>
            </dl>
            <p v-if="!check.overApplied && check.remainder > 0n" class="text-right text-slate-500">{{ t('payments.dialog.remainder_hint') }}</p>
        </div>

        <label class="block">
            <span class="text-slate-600">{{ t('payments.notes') }}</span>
            <textarea v-model="form.notes" rows="2" maxlength="5000" class="mt-0.5 w-full rounded border border-slate-300 px-2 py-1" />
        </label>
    </FormDialog>
</template>
