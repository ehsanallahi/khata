<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useAccountsStore } from '@/features/accounts/store';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { newIdempotencyKey, type WriteOptions } from '@/lib/api';
import { errorMessage, fieldError } from '@/lib/errors';
import Combobox from '@/ui/Combobox.vue';
import FormDialog from '@/ui/FormDialog.vue';
import type { PartyFormValues } from './types';

/**
 * Create or edit a customer or vendor. The caller supplies the save, so this
 * stays free of either feature. The control account is optional: empty uses
 * the system receivable or payable account. Currency is locked by the server
 * once the party has documents (party_in_use).
 */
const props = defineProps<{
    open: boolean;
    kind: 'customer' | 'vendor';
    initial: PartyFormValues | null;
    save: (values: PartyFormValues, options: WriteOptions) => Promise<void>;
}>();

const emit = defineEmits<{ close: []; saved: [] }>();

const session = useSessionStore();
const accounts = useAccountsStore();
const saving = ref(false);
const error = ref<unknown>(null);
let key = newIdempotencyKey();

const ADDRESS = ['line1', 'line2', 'city', 'region', 'postal_code', 'country'] as const;
type AddressField = (typeof ADDRESS)[number];

const form = reactive({
    name: '',
    email: '',
    currency: '',
    terms: '30',
    account: null as number | null,
    address: { line1: '', line2: '', city: '', region: '', postal_code: '', country: '' } as Record<AddressField, string>,
});

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }
        void accounts.ensureLoaded();
        const initial = props.initial;
        form.name = initial?.name ?? '';
        form.email = initial?.email ?? '';
        form.currency = initial?.currency ?? session.activeTenant?.base_currency ?? 'USD';
        form.terms = String(initial?.payment_terms_days ?? 30);
        form.account = initial?.control_account_id ?? null;
        for (const field of ADDRESS) {
            form.address[field] = initial?.address[field] ?? '';
        }
        error.value = null;
        key = newIdempotencyKey();
    },
);

const controlType = computed(() => (props.kind === 'customer' ? 'asset' : 'liability'));
const controlOptions = computed(() => accounts.postingOptions.filter((option) => accounts.byId.get(option.id)?.type === controlType.value));
const title = computed(() =>
    props.initial === null ? t(`documents.party.new_${props.kind}`) : t(`documents.party.edit_${props.kind}`, { name: props.initial.name }),
);

async function submit(): Promise<void> {
    saving.value = true;
    error.value = null;
    const address: Record<string, string> = {};
    for (const field of ADDRESS) {
        if (form.address[field].trim() !== '') {
            address[field] = form.address[field].trim();
        }
    }
    try {
        await props.save(
            {
                name: form.name.trim(),
                email: form.email.trim() === '' ? null : form.email.trim(),
                currency: form.currency.trim().toUpperCase(),
                payment_terms_days: Number.parseInt(form.terms, 10) || 0,
                control_account_id: form.account,
                address,
            },
            { idempotencyKey: key },
        );
        emit('saved');
    } catch (caught) {
        error.value = caught;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <FormDialog :open="open" :title="title" :saving="saving" :error="error === null ? null : errorMessage(error)" width="xl" @submit="submit" @cancel="emit('close')">
        <div class="grid grid-cols-[9rem_1fr] items-center gap-x-3 gap-y-2">
            <label for="party-name">{{ t('documents.party.name') }}</label>
            <div>
                <input id="party-name" v-model="form.name" required maxlength="255" class="w-full rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'name') !== null || undefined">
                <p v-if="fieldError(error, 'name')" class="text-red-700">{{ fieldError(error, 'name') }}</p>
            </div>

            <label for="party-email">{{ t('documents.party.email') }}</label>
            <div>
                <input id="party-email" v-model="form.email" type="email" maxlength="255" class="w-full rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'email') !== null || undefined">
                <p v-if="fieldError(error, 'email')" class="text-red-700">{{ fieldError(error, 'email') }}</p>
            </div>

            <label for="party-currency">{{ t('documents.party.currency') }}</label>
            <div>
                <input id="party-currency" v-model="form.currency" required maxlength="3" class="w-20 rounded border border-slate-300 px-2 py-1 font-mono uppercase" :aria-invalid="fieldError(error, 'currency') !== null || undefined" aria-describedby="party-currency-hint">
                <p id="party-currency-hint" class="text-slate-500">{{ t('documents.party.currency_hint') }}</p>
            </div>

            <label for="party-terms">{{ t('documents.party.terms') }}</label>
            <div class="flex items-center gap-2">
                <input id="party-terms" v-model="form.terms" type="number" min="0" max="365" class="w-20 rounded border border-slate-300 px-2 py-1 text-right tabular" :aria-invalid="fieldError(error, 'payment_terms_days') !== null || undefined">
                <span class="text-slate-500">{{ t('documents.party.days') }}</span>
            </div>

            <label for="party-account">{{ t(`documents.party.control_${kind}`) }}</label>
            <div class="rounded border border-slate-300">
                <Combobox v-model="form.account" input-id="party-account" :label="t(`documents.party.control_${kind}`)" :placeholder="t('documents.party.control_default')" :options="controlOptions" />
            </div>

            <template v-if="kind === 'customer'">
                <span class="self-start pt-1">{{ t('documents.party.address') }}</span>
                <div class="grid grid-cols-2 gap-2">
                    <input v-for="field in ADDRESS" :key="field" v-model="form.address[field]" maxlength="255" :placeholder="t(`documents.party.address_${field}`)" :aria-label="t(`documents.party.address_${field}`)" class="rounded border border-slate-300 px-2 py-1" :class="field === 'line1' || field === 'line2' ? 'col-span-2' : ''">
                </div>
            </template>
        </div>
    </FormDialog>
</template>
