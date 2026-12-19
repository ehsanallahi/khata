<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useAccountsStore } from '@/features/accounts/store';
import { useSettingsStore } from '@/features/settings/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { errorMessage } from '@/lib/errors';
import Combobox from '@/ui/Combobox.vue';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import { bankingApi } from './api';
import type { BankRule, BankRuleField, BankRuleOperator, BankRulePayload } from './types';

const settings = useSettingsStore();
const accountsStore = useAccountsStore();

const rules = ref<BankRule[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
const dialogOpen = ref(false);
const editing = ref<BankRule | null>(null);
const deleteTarget = ref<BankRule | null>(null);
const saving = ref(false);
const idempotencyKey = ref(newIdempotencyKey());

const form = ref<BankRulePayload>({
    name: '',
    bank_account_id: null,
    priority: 10,
    match_field: 'description',
    match_operator: 'contains',
    match_value: '',
    target_account_id: 0,
    set_description: '',
    is_active: true,
});

const targetAccountId = ref<number | null>(null);

onMounted(async () => {
    await Promise.all([settings.ensureReference(), accountsStore.load(), loadRules()]);
});

async function loadRules(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await bankingApi.rules();
        rules.value = res.items;
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function openNew(): void {
    editing.value = null;
    idempotencyKey.value = newIdempotencyKey();
    targetAccountId.value = null;
    form.value = {
        name: '',
        bank_account_id: null,
        priority: 10,
        match_field: 'description',
        match_operator: 'contains',
        match_value: '',
        target_account_id: 0,
        set_description: '',
        is_active: true,
    };
    dialogOpen.value = true;
}

function openEdit(rule: BankRule): void {
    editing.value = rule;
    idempotencyKey.value = newIdempotencyKey();
    targetAccountId.value = rule.target_account?.id ?? null;
    form.value = {
        name: rule.name,
        bank_account_id: rule.bank_account?.id ?? null,
        priority: rule.priority,
        match_field: rule.match_field,
        match_operator: rule.match_operator,
        match_value: rule.match_value,
        target_account_id: rule.target_account?.id ?? 0,
        set_description: rule.set_description ?? '',
        is_active: rule.is_active,
    };
    dialogOpen.value = true;
}

async function saveRule(): Promise<void> {
    if (targetAccountId.value === null) {
        return;
    }
    saving.value = true;
    error.value = null;
    try {
        const payload: BankRulePayload = {
            ...form.value,
            target_account_id: targetAccountId.value,
            set_description: form.value.set_description?.trim() || null,
        };
        if (editing.value === null) {
            await bankingApi.createRule(payload, { idempotencyKey: idempotencyKey.value });
        } else {
            await bankingApi.updateRule(editing.value.id, payload, { idempotencyKey: idempotencyKey.value });
        }
        dialogOpen.value = false;
        await loadRules();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        saving.value = false;
    }
}

async function confirmDelete(): Promise<void> {
    if (deleteTarget.value === null) {
        return;
    }
    saving.value = true;
    error.value = null;
    try {
        await bankingApi.deleteRule(deleteTarget.value.id);
        deleteTarget.value = null;
        await loadRules();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <h1 class="text-lg font-semibold text-slate-900">{{ t('banking.rules.title') }}</h1>
            <button type="button" class="rounded bg-blue-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-800" @click="openNew">
                {{ t('banking.rules.new') }}
            </button>
        </div>

        <p v-if="error !== null" role="alert" class="rounded border border-rose-300 bg-rose-50 px-3 py-2 text-sm text-rose-800">
            {{ error }}
        </p>

        <div class="overflow-hidden rounded border border-slate-300 bg-white">
            <p v-if="loading" class="p-4 text-sm text-slate-500">{{ t('common.loading') }}</p>
            <p v-else-if="rules.length === 0" class="p-6 text-center text-sm text-slate-500">{{ t('banking.rules.empty') }}</p>
            <table v-else class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="px-3 py-2">{{ t('common.name') }}</th>
                        <th class="px-3 py-2">{{ t('banking.rules.condition') }}</th>
                        <th class="px-3 py-2">{{ t('banking.rules.target_account') }}</th>
                        <th class="px-3 py-2">{{ t('banking.rules.bank_scope') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('banking.rules.priority') }}</th>
                        <th class="px-3 py-2 text-right">{{ t('common.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="rule in rules" :key="rule.id" class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-medium text-slate-900">{{ rule.name }}</td>
                        <td class="px-3 py-2 text-xs text-slate-700">
                            {{ rule.match_field }} {{ rule.match_operator }} "{{ rule.match_value }}"
                        </td>
                        <td class="px-3 py-2 text-xs text-slate-700">
                            {{ rule.target_account ? `${rule.target_account.code} · ${rule.target_account.name}` : '—' }}
                        </td>
                        <td class="px-3 py-2 text-xs text-slate-600">
                            {{ rule.bank_account?.name ?? t('banking.rules.all_banks') }}
                        </td>
                        <td class="px-3 py-2 text-right font-mono text-xs">{{ rule.priority }}</td>
                        <td class="space-x-2 px-3 py-2 text-right text-xs">
                            <button type="button" class="text-blue-700 underline" @click="openEdit(rule)">{{ t('common.edit') }}</button>
                            <button type="button" class="text-rose-700 underline" @click="deleteTarget = rule">{{ t('common.delete') }}</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Create / Edit Rule modal -->
        <div v-if="dialogOpen" class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/40 p-4">
            <div role="dialog" aria-modal="true" :aria-label="editing ? t('banking.rules.edit') : t('banking.rules.new')" class="w-full max-w-lg rounded border border-slate-300 bg-white p-4 shadow-lg">
                <h2 class="mb-3 text-base font-semibold text-slate-900">
                    {{ editing ? t('banking.rules.edit') : t('banking.rules.new') }}
                </h2>
                <div class="space-y-3 text-sm">
                    <label class="block">
                        <span class="text-xs font-medium text-slate-700">{{ t('common.name') }}</span>
                        <input v-model="form.name" type="text" class="mt-0.5 w-full rounded border border-slate-300 px-2.5 py-1.5">
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block">
                            <span class="text-xs font-medium text-slate-700">{{ t('banking.rules.bank_scope') }}</span>
                            <select v-model="form.bank_account_id" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2.5 py-1.5">
                                <option :value="null">{{ t('banking.rules.all_banks') }}</option>
                                <option v-for="bank in settings.activeBankAccounts" :key="bank.id" :value="bank.id">{{ bank.name }}</option>
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-xs font-medium text-slate-700">{{ t('banking.rules.priority') }}</span>
                            <input v-model.number="form.priority" type="number" min="0" max="10000" class="mt-0.5 w-full rounded border border-slate-300 px-2.5 py-1.5">
                        </label>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <label class="block">
                            <span class="text-xs font-medium text-slate-700">{{ t('banking.rules.field') }}</span>
                            <select v-model="form.match_field as BankRuleField" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1.5">
                                <option value="description">{{ t('common.description') }}</option>
                                <option value="reference">{{ t('common.reference') }}</option>
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-xs font-medium text-slate-700">{{ t('banking.rules.operator') }}</span>
                            <select v-model="form.match_operator as BankRuleOperator" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1.5">
                                <option value="contains">contains</option>
                                <option value="starts_with">starts_with</option>
                                <option value="ends_with">ends_with</option>
                                <option value="equals">equals</option>
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-xs font-medium text-slate-700">{{ t('banking.rules.value') }}</span>
                            <input v-model="form.match_value" type="text" class="mt-0.5 w-full rounded border border-slate-300 px-2 py-1.5">
                        </label>
                    </div>
                    <div>
                        <label class="mb-0.5 block text-xs font-medium text-slate-700" for="rule-target-account">{{ t('banking.rules.target_account') }}</label>
                        <Combobox
                            v-model="targetAccountId"
                            input-id="rule-target-account"
                            :options="accountsStore.postingOptions"
                            :label="t('banking.rules.target_account')"
                        />
                    </div>
                    <label class="block">
                        <span class="text-xs font-medium text-slate-700">{{ t('banking.rules.set_description') }}</span>
                        <input v-model="form.set_description" type="text" class="mt-0.5 w-full rounded border border-slate-300 px-2.5 py-1.5">
                    </label>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded border border-slate-300 px-3 py-1.5 text-sm" @click="dialogOpen = false">{{ t('common.cancel') }}</button>
                    <button
                        type="button"
                        class="rounded bg-blue-700 px-3 py-1.5 text-sm font-medium text-white disabled:opacity-50"
                        :disabled="saving || targetAccountId === null || form.name.trim() === '' || form.match_value.trim() === ''"
                        @click="saveRule"
                    >
                        {{ t('common.save') }}
                    </button>
                </div>
            </div>
        </div>

        <ConfirmDialog
            :open="deleteTarget !== null"
            :title="t('banking.rules.delete_title')"
            :message="t('banking.rules.delete_confirm')"
            :confirm-label="t('common.delete')"
            :busy="saving"
            @cancel="deleteTarget = null"
            @confirm="confirmDelete"
        />
    </div>
</template>
