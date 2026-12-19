<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import AuditTrail from '@/features/audit/AuditTrail.vue';
import { useSessionStore } from '@/features/auth/store';
import PartyFormDialog from '@/features/documents/PartyFormDialog.vue';
import type { PartyFormValues } from '@/features/documents/types';
import { paymentsApi } from '@/features/payments/api';
import PaymentDialog from '@/features/payments/PaymentDialog.vue';
import PaymentTable from '@/features/payments/PaymentTable.vue';
import type { Payment } from '@/features/payments/types';
import { t } from '@/i18n';
import { newIdempotencyKey, type WriteOptions } from '@/lib/api';
import { errorMessage } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import MoneyText from '@/ui/MoneyText.vue';
import { creditNotesApi, customersApi, invoicesApi } from './api';
import CreditNoteTable from './CreditNoteTable.vue';
import { customerToForm, formToCustomer } from './customerForm';
import InvoiceTable from './InvoiceTable.vue';
import { useSalesStore } from './store';
import { ADDRESS_FIELDS, type CreditNote, type Customer, type Invoice } from './types';

/**
 * A customer's account: what they owe, the credit they hold, and their
 * invoices, credit notes and payments. A customer with documents is
 * archived, not deleted (party_in_use).
 */
const props = defineProps<{ id: number }>();

const router = useRouter();
const session = useSessionStore();
const sales = useSalesStore();

const customer = ref<Customer | null>(null);
const invoices = ref<Invoice[]>([]);
const creditNotes = ref<CreditNote[]>([]);
const payments = ref<Payment[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);
const historyKey = ref(0);

const editing = ref(false);
const paying = ref(false);
const action = ref<'archive' | 'restore' | 'delete' | null>(null);
const busy = ref(false);
const actionError = ref<string | null>(null);
let actionKey = newIdempotencyKey();

async function load(): Promise<void> {
    loadError.value = null;
    loading.value = true;
    try {
        const [loaded, invoicePage, creditPage, paymentPage] = await Promise.all([
            customersApi.get(props.id),
            invoicesApi.list({ party_id: props.id, per_page: 50, sort: '-date' }),
            creditNotesApi.list({ party_id: props.id, per_page: 50, sort: '-date' }),
            paymentsApi.list({ party_id: props.id, direction: 'received', per_page: 50, sort: '-date' }),
        ]);
        customer.value = loaded;
        invoices.value = invoicePage.items;
        creditNotes.value = creditPage.items;
        payments.value = paymentPage.items;
    } catch (caught) {
        loadError.value = caught;
    } finally {
        loading.value = false;
    }
}

watch(() => props.id, load, { immediate: true });

async function save(values: PartyFormValues, options: WriteOptions): Promise<void> {
    await customersApi.update(props.id, formToCustomer(values), options);
}

async function onSaved(): Promise<void> {
    editing.value = false;
    sales.invalidatePicker();
    await load();
    historyKey.value++;
}

function ask(kind: 'archive' | 'restore' | 'delete'): void {
    action.value = kind;
    actionError.value = null;
    actionKey = newIdempotencyKey();
}

async function confirm(): Promise<void> {
    if (action.value === null) {
        return;
    }
    busy.value = true;
    actionError.value = null;
    try {
        if (action.value === 'delete') {
            await customersApi.remove(props.id, { idempotencyKey: actionKey });
            sales.invalidatePicker();
            action.value = null;
            await router.push({ name: 'customers' });
            return;
        }
        await customersApi.update(props.id, { is_archived: action.value === 'archive' }, { idempotencyKey: actionKey });
        sales.invalidatePicker();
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
}

const address = computed(() => ADDRESS_FIELDS.map((field) => customer.value?.billing_address?.[field] ?? '').filter((line) => line !== ''));
const dialog = computed(() => {
    const kind = action.value;
    const name = customer.value?.name ?? '';

    return kind === null
        ? { title: '', message: '' }
        : { title: t(`documents.party.confirm.${kind}_title`, { name }), message: t(`documents.party.confirm.${kind}_message`, { name }) };
});
</script>

<template>
    <section class="space-y-4">
        <RouterLink :to="{ name: 'customers' }" class="text-blue-800 hover:underline">{{ t('sales.customers.title') }}</RouterLink>
        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>
        <div v-if="customer === null && loadError === null" class="h-40 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <template v-if="customer !== null">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-lg font-semibold">
                        {{ customer.name }}
                        <span v-if="customer.is_archived" class="ml-1 rounded bg-slate-200 px-1.5 text-xs font-medium">{{ t('settings.archived') }}</span>
                    </h1>
                    <p class="text-slate-600">
                        {{ customer.email ?? t('documents.party.no_email') }} · <span class="font-mono">{{ customer.currency }}</span> ·
                        {{ t('documents.party.terms_text', { days: customer.payment_terms_days }) }}
                    </p>
                    <p v-if="address.length > 0" class="text-slate-600">{{ address.join(', ') }}</p>
                </div>
                <div v-if="session.canWrite" class="flex flex-wrap gap-2">
                    <button type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" @click="editing = true">{{ t('common.edit') }}</button>
                    <button type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" @click="ask(customer.is_archived ? 'restore' : 'archive')">
                        {{ customer.is_archived ? t('settings.restore') : t('settings.archive') }}
                    </button>
                    <button type="button" class="rounded border border-red-300 px-3 py-1 text-red-800 hover:bg-red-50" @click="ask('delete')">{{ t('documents.party.delete') }}</button>
                    <template v-if="!customer.is_archived">
                        <button type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" @click="paying = true">{{ t('sales.actions.record_payment') }}</button>
                        <RouterLink :to="{ name: 'invoice-new', query: { customer: customer.id } }" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800">
                            {{ t('sales.invoices.new') }}
                        </RouterLink>
                    </template>
                </div>
            </header>

            <dl class="flex gap-8 rounded border border-slate-300 bg-white px-4 py-3">
                <div>
                    <dt class="text-slate-600">{{ t('documents.party.outstanding') }}</dt>
                    <dd class="text-xl font-semibold"><MoneyText :value="customer.outstanding" /></dd>
                </div>
                <div>
                    <dt class="text-slate-600">{{ t('documents.party.credit') }}</dt>
                    <dd class="text-xl font-semibold"><MoneyText :value="customer.credit" /></dd>
                </div>
            </dl>

            <section class="space-y-1.5">
                <h2 class="font-semibold">{{ t('sales.invoices.title') }}</h2>
                <InvoiceTable :invoices="invoices" :loading="loading" :show-customer="false" />
            </section>
            <section v-if="creditNotes.length > 0" class="space-y-1.5">
                <h2 class="font-semibold">{{ t('sales.credit_notes.title') }}</h2>
                <CreditNoteTable :credit-notes="creditNotes" :show-customer="false" />
            </section>
            <section class="space-y-1.5">
                <h2 class="font-semibold">{{ t('payments.title') }}</h2>
                <PaymentTable :payments="payments" :show-party="false" />
            </section>

            <AuditTrail :id="customer.id" type="customers" :refresh-key="historyKey" />

            <PartyFormDialog :open="editing" kind="customer" :initial="customerToForm(customer)" :save="save" @close="editing = false" @saved="onSaved" />
            <PaymentDialog :open="paying" direction="received" :party-id="customer.id" @close="paying = false" @recorded="onPaid" />
        </template>

        <ConfirmDialog
            :open="action !== null"
            :title="dialog.title"
            :message="dialog.message"
            :confirm-label="action === null ? '' : action === 'delete' ? t('documents.party.delete') : t(`settings.${action}`)"
            :danger="action === 'delete'"
            :busy="busy"
            :error="actionError"
            @confirm="confirm"
            @cancel="action = null"
        />
    </section>
</template>
