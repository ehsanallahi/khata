<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useAccountsStore } from '@/features/accounts/store';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { formatDate } from '@/lib/dates';
import { errorMessage, fieldError } from '@/lib/errors';
import Combobox from '@/ui/Combobox.vue';
import FormDialog from '@/ui/FormDialog.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { useSettingsStore } from './store';
import type { BankAccount } from './types';

/**
 * Bank and cash accounts that payments and expenses go through. Each sits on
 * one postable asset account of the chart; its balance is that account's.
 * Reconciliation (phase 5) builds on these.
 */
const store = useSettingsStore();
const accounts = useAccountsStore();
const session = useSessionStore();

const loaded = ref(false);
const loadError = ref<unknown>(null);
const showArchived = ref(false);

const editing = ref<BankAccount | null>(null);
const open = ref(false);
const saving = ref(false);
const error = ref<unknown>(null);
const form = reactive({ name: '', accountId: null as number | null, currency: '' });
let key = newIdempotencyKey();

onMounted(async () => {
    try {
        await Promise.all([store.loadBankAccounts(), accounts.ensureLoaded()]);
    } catch (caught) {
        loadError.value = caught;
    } finally {
        loaded.value = true;
    }
});

const rows = computed(() => store.bankAccounts.filter((bank) => showArchived.value || !bank.is_archived));
const assetOptions = computed(() => accounts.postingOptions.filter((option) => accounts.byId.get(option.id)?.type === 'asset'));
const base = computed(() => session.activeTenant?.base_currency ?? 'USD');

function edit(bank: BankAccount | null): void {
    editing.value = bank;
    form.name = bank?.name ?? '';
    form.accountId = bank?.account?.id ?? null;
    form.currency = bank?.currency ?? base.value;
    error.value = null;
    key = newIdempotencyKey();
    open.value = true;
}

async function save(): Promise<void> {
    saving.value = true;
    error.value = null;
    try {
        await store.saveBankAccount(
            editing.value?.id ?? null,
            { name: form.name.trim(), account_id: form.accountId ?? 0, currency: form.currency.trim().toUpperCase() },
            { idempotencyKey: key },
        );
        open.value = false;
    } catch (caught) {
        error.value = caught;
    } finally {
        saving.value = false;
    }
}

async function toggleArchived(bank: BankAccount): Promise<void> {
    loadError.value = null;
    try {
        await store.saveBankAccount(bank.id, { is_archived: !bank.is_archived });
    } catch (caught) {
        loadError.value = caught;
    }
}
</script>

<template>
    <section class="max-w-4xl space-y-3">
        <header class="flex items-center justify-between">
            <h1 class="text-lg font-semibold">{{ t('settings.bank_accounts.title') }}</h1>
            <div class="flex items-center gap-3">
                <label class="flex items-center gap-1.5"><input v-model="showArchived" type="checkbox"> {{ t('settings.show_archived') }}</label>
                <button v-if="session.canWrite" type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="edit(null)">
                    {{ t('settings.bank_accounts.new') }}
                </button>
            </div>
        </header>
        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>

        <table class="w-full border-collapse bg-white">
            <caption class="sr-only">{{ t('settings.bank_accounts.title') }}</caption>
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('settings.name') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('settings.bank_accounts.ledger_account') }}</th>
                    <th scope="col" class="w-24 px-2 py-1.5 font-medium">{{ t('settings.currency') }}</th>
                    <th scope="col" class="w-36 px-2 py-1.5 font-medium">{{ t('settings.bank_accounts.last_reconciled') }}</th>
                    <th v-if="session.canWrite" scope="col" class="w-40 px-2 py-1.5"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <SkeletonRows v-if="!loaded" :columns="5" :rows="3" />
                <tr v-for="bank in rows" v-else :key="bank.id" class="border-b border-slate-100" :class="bank.is_archived ? 'text-slate-400' : ''">
                    <td class="px-2 py-1">{{ bank.name }} <span v-if="bank.is_archived" class="text-xs">({{ t('settings.archived') }})</span></td>
                    <td class="px-2 py-1">
                        <RouterLink v-if="bank.account !== null" :to="{ name: 'account-ledger', params: { id: bank.account.id } }" class="hover:underline">
                            <span class="font-mono">{{ bank.account.code }}</span> · {{ bank.account.name }}
                        </RouterLink>
                    </td>
                    <td class="px-2 py-1 font-mono">{{ bank.currency }}</td>
                    <td class="px-2 py-1">{{ bank.last_reconciled_on === null ? t('settings.bank_accounts.never') : formatDate(bank.last_reconciled_on) }}</td>
                    <td v-if="session.canWrite" class="px-2 py-1 text-right whitespace-nowrap">
                        <button type="button" class="px-1.5 text-blue-800 hover:underline" @click="edit(bank)">{{ t('common.edit') }}</button>
                        <button type="button" class="px-1.5 text-blue-800 hover:underline" @click="toggleArchived(bank)">
                            {{ bank.is_archived ? t('settings.restore') : t('settings.archive') }}
                        </button>
                    </td>
                </tr>
                <tr v-if="loaded && rows.length === 0">
                    <td colspan="5" class="px-2 py-4 text-center text-slate-500">{{ t('settings.bank_accounts.empty') }}</td>
                </tr>
            </tbody>
        </table>

        <FormDialog
            :open="open"
            :title="editing === null ? t('settings.bank_accounts.new') : t('settings.bank_accounts.edit', { name: editing.name })"
            :saving="saving"
            :error="error === null ? null : errorMessage(error)"
            @submit="save"
            @cancel="open = false"
        >
            <div class="grid grid-cols-[9rem_1fr] items-center gap-x-3 gap-y-2">
                <label for="bank-name">{{ t('settings.name') }}</label>
                <div>
                    <input id="bank-name" v-model="form.name" required maxlength="255" class="w-full rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'name') !== null || undefined">
                    <p v-if="fieldError(error, 'name')" class="text-red-700">{{ fieldError(error, 'name') }}</p>
                </div>
                <label for="bank-account">{{ t('settings.bank_accounts.ledger_account') }}</label>
                <div>
                    <div class="rounded border border-slate-300">
                        <Combobox v-model="form.accountId" input-id="bank-account" :label="t('settings.bank_accounts.ledger_account')" :options="assetOptions" :invalid="fieldError(error, 'account_id') !== null" />
                    </div>
                    <p v-if="fieldError(error, 'account_id')" class="text-red-700">{{ fieldError(error, 'account_id') }}</p>
                </div>
                <label for="bank-currency">{{ t('settings.currency') }}</label>
                <div>
                    <input id="bank-currency" v-model="form.currency" required maxlength="3" class="w-20 rounded border border-slate-300 px-2 py-1 font-mono uppercase" :aria-invalid="fieldError(error, 'currency') !== null || undefined">
                    <p v-if="fieldError(error, 'currency')" class="text-red-700">{{ fieldError(error, 'currency') }}</p>
                </div>
            </div>
        </FormDialog>
    </section>
</template>
