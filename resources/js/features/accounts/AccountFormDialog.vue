<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { errorMessage, fieldError } from '@/lib/errors';
import Combobox from '@/ui/Combobox.vue';
import type { ComboboxOption } from '@/ui/combobox';
import { useAccountsStore } from './store';
import { ACCOUNT_TYPES, type Account, type AccountInput, type AccountType } from './types';

/**
 * Create or edit an account (FR-1.2). A chosen parent fixes the type:
 * sub-accounts share their parent's type, and the server refuses otherwise.
 */
const props = defineProps<{
    open: boolean;
    /** The account being edited, or null to create one. */
    account: Account | null;
    /** Pre-selected parent when adding a sub-account. */
    parentId?: number | null;
}>();

const emit = defineEmits<{ close: []; saved: [account: Account] }>();

const store = useAccountsStore();
const dialog = ref<HTMLDialogElement | null>(null);
const codeInput = ref<HTMLInputElement | null>(null);
const saving = ref(false);
const error = ref<unknown>(null);
let idempotencyKey = newIdempotencyKey();

const form = reactive<AccountInput>({
    code: '',
    name: '',
    type: 'asset',
    parent_id: null,
    currency: null,
    is_postable: true,
});

const parent = computed(() => (form.parent_id === null ? null : (store.byId.get(form.parent_id) ?? null)));

/** Active accounts of any type, minus the account itself and its subtree. */
const parentOptions = computed<ComboboxOption[]>(() => {
    const excluded = new Set<number>();
    const exclude = (account: Account): void => {
        excluded.add(account.id);
        account.children.forEach(exclude);
    };
    if (props.account !== null) {
        const self = store.byId.get(props.account.id);
        if (self !== undefined) {
            exclude(self);
        }
    }

    return store.allOptions.filter((option) => !excluded.has(option.id) && store.byId.get(option.id)?.is_archived === false);
});

watch(
    () => props.open,
    async (open) => {
        const element = dialog.value;
        if (element === null) {
            return;
        }
        if (open) {
            reset();
            element.showModal();
            await nextTick();
            codeInput.value?.focus();
        } else if (element.open) {
            element.close();
        }
    },
    { flush: 'post' },
);

// A parent decides the type.
watch(parent, (chosen) => {
    if (chosen !== null) {
        form.type = chosen.type;
    }
});

function reset(): void {
    const account = props.account;
    form.code = account?.code ?? '';
    form.name = account?.name ?? '';
    form.parent_id = account?.parent_id ?? props.parentId ?? null;
    form.type = account?.type ?? (form.parent_id !== null ? (store.byId.get(form.parent_id)?.type ?? 'asset') : 'asset');
    form.currency = account?.currency ?? null;
    form.is_postable = account?.is_postable ?? true;
    error.value = null;
    idempotencyKey = newIdempotencyKey();
}

async function submit(): Promise<void> {
    saving.value = true;
    error.value = null;

    const input: AccountInput = {
        ...form,
        code: form.code.trim(),
        name: form.name.trim(),
        currency: form.currency === null || form.currency.trim() === '' ? null : form.currency.trim().toUpperCase(),
    };

    try {
        const saved =
            props.account === null
                ? await store.create(input, { idempotencyKey })
                : await store.update(props.account.id, input, { idempotencyKey });
        emit('saved', saved);
    } catch (caught) {
        error.value = caught;
    } finally {
        saving.value = false;
    }
}

function onCancel(event: Event): void {
    event.preventDefault();
    if (!saving.value) {
        emit('close');
    }
}

const typeLocked = computed(() => parent.value !== null);
</script>

<template>
    <dialog
        ref="dialog"
        class="w-full max-w-lg rounded border border-slate-300 p-0 shadow-xl backdrop:bg-slate-900/40"
        aria-labelledby="account-form-title"
        @cancel="onCancel"
    >
        <form class="space-y-3 p-4" novalidate @submit.prevent="submit">
            <h2 id="account-form-title" class="text-base font-semibold">
                {{ account === null ? t('accounts.form.create_title') : t('accounts.form.edit_title', { code: account.code }) }}
            </h2>

            <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-2 py-1 text-red-800">
                {{ errorMessage(error) }}
            </p>

            <div class="grid grid-cols-[8rem_1fr] items-center gap-x-3 gap-y-2">
                <label for="account-code">{{ t('accounts.code') }}</label>
                <div>
                    <input
                        id="account-code"
                        ref="codeInput"
                        v-model="form.code"
                        required
                        maxlength="20"
                        class="w-32 rounded border border-slate-300 px-2 py-1 font-mono"
                        :aria-invalid="fieldError(error, 'code') !== null || undefined"
                        aria-describedby="account-code-error"
                    >
                    <p v-if="fieldError(error, 'code')" id="account-code-error" class="text-red-700">{{ fieldError(error, 'code') }}</p>
                </div>

                <label for="account-name">{{ t('accounts.name') }}</label>
                <div>
                    <input
                        id="account-name"
                        v-model="form.name"
                        required
                        maxlength="255"
                        class="w-full rounded border border-slate-300 px-2 py-1"
                        :aria-invalid="fieldError(error, 'name') !== null || undefined"
                    >
                    <p v-if="fieldError(error, 'name')" class="text-red-700">{{ fieldError(error, 'name') }}</p>
                </div>

                <label for="account-parent">{{ t('accounts.parent') }}</label>
                <div class="rounded border border-slate-300">
                    <Combobox
                        v-model="form.parent_id"
                        input-id="account-parent"
                        :label="t('accounts.parent')"
                        :placeholder="t('accounts.form.no_parent')"
                        :options="parentOptions"
                    />
                </div>

                <label for="account-type">{{ t('accounts.type') }}</label>
                <div>
                    <select
                        id="account-type"
                        v-model="form.type"
                        class="rounded border border-slate-300 px-2 py-1 disabled:bg-slate-100"
                        :disabled="typeLocked"
                        :aria-describedby="typeLocked ? 'account-type-hint' : undefined"
                    >
                        <option v-for="type in ACCOUNT_TYPES" :key="type" :value="type">{{ t(`accounts.types.${type as AccountType}`) }}</option>
                    </select>
                    <p v-if="typeLocked" id="account-type-hint" class="text-slate-500">{{ t('accounts.form.type_from_parent') }}</p>
                </div>

                <label for="account-currency">{{ t('accounts.currency') }}</label>
                <div>
                    <input
                        id="account-currency"
                        v-model="form.currency"
                        maxlength="3"
                        :placeholder="t('accounts.form.any_currency')"
                        class="w-24 rounded border border-slate-300 px-2 py-1 font-mono uppercase"
                        aria-describedby="account-currency-hint"
                    >
                    <p id="account-currency-hint" class="text-slate-500">{{ t('accounts.form.currency_hint') }}</p>
                </div>

                <span />
                <label class="flex items-center gap-2">
                    <input v-model="form.is_postable" type="checkbox">
                    {{ t('accounts.form.postable') }}
                </label>
            </div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" :disabled="saving" @click="emit('close')">
                    {{ t('common.cancel') }}
                </button>
                <button type="submit" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800 disabled:opacity-60" :disabled="saving">
                    {{ saving ? t('common.saving') : t('common.save') }}
                </button>
            </div>
        </form>
    </dialog>
</template>
