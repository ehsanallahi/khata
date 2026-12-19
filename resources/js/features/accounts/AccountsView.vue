<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { errorMessage } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import MoneyText from '@/ui/MoneyText.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import AccountFormDialog from './AccountFormDialog.vue';
import { accountsApi } from './api';
import { useAccountsStore } from './store';
import type { Account } from './types';

/**
 * FR-1.5: the chart as a tree with each account's balance, exportable to
 * CSV. Parents show the roll-up of everything beneath them.
 */
const store = useAccountsStore();
const session = useSessionStore();

const loadError = ref<unknown>(null);
const asOf = ref('');
const showArchived = ref(false);
const collapsed = ref(new Set<number>());

const formOpen = ref(false);
const editing = ref<Account | null>(null);
const newParentId = ref<number | null>(null);

type Pending = { kind: 'archive' | 'restore' | 'delete'; account: Account };
const pending = ref<Pending | null>(null);
const pendingBusy = ref(false);
const pendingError = ref<string | null>(null);

onMounted(() => reload());

async function reload(): Promise<void> {
    loadError.value = null;
    try {
        await store.load(asOf.value === '' ? null : asOf.value);
    } catch (caught) {
        loadError.value = caught;
    }
}

/** Rows to show: depth-first, skipping collapsed subtrees and, unless asked, archived accounts. */
const rows = computed<Account[]>(() => {
    const out: Account[] = [];
    const walk = (accounts: Account[]): void => {
        for (const account of accounts) {
            if (account.is_archived && !showArchived.value) {
                continue;
            }
            out.push(account);
            if (!collapsed.value.has(account.id)) {
                walk(account.children);
            }
        }
    };
    walk(store.tree);

    return out;
});

function toggle(account: Account): void {
    const next = new Set(collapsed.value);
    if (next.has(account.id)) {
        next.delete(account.id);
    } else {
        next.add(account.id);
    }
    collapsed.value = next;
}

function openCreate(parentId: number | null = null): void {
    editing.value = null;
    newParentId.value = parentId;
    formOpen.value = true;
}

function openEdit(account: Account): void {
    editing.value = account;
    newParentId.value = null;
    formOpen.value = true;
}

function ask(kind: Pending['kind'], account: Account): void {
    pending.value = { kind, account };
    pendingError.value = null;
}

const pendingText = computed(() => {
    const action = pending.value;
    if (action === null) {
        return { title: '', message: '', confirm: '' };
    }
    const name = `${action.account.code} ${action.account.name}`;

    return {
        title: t(`accounts.confirm.${action.kind}_title`),
        message: t(`accounts.confirm.${action.kind}_message`, { name }),
        confirm: t(`accounts.actions.${action.kind}`),
    };
});

async function confirmPending(): Promise<void> {
    const action = pending.value;
    if (action === null) {
        return;
    }
    pendingBusy.value = true;
    pendingError.value = null;
    try {
        const key = newIdempotencyKey();
        if (action.kind === 'delete') {
            await store.remove(action.account.id, { idempotencyKey: key });
        } else {
            await store.update(action.account.id, { is_archived: action.kind === 'archive' }, { idempotencyKey: key });
        }
        pending.value = null;
    } catch (caught) {
        pendingError.value = errorMessage(caught);
    } finally {
        pendingBusy.value = false;
    }
}

const exportUrl = computed(() => accountsApi.exportUrl(asOf.value === '' ? null : asOf.value));
</script>

<template>
    <section class="space-y-3">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <h1 class="text-lg font-semibold">{{ t('accounts.title') }}</h1>
            <div class="flex flex-wrap items-end gap-3">
                <label class="flex flex-col">
                    <span class="text-slate-600">{{ t('accounts.as_of') }}</span>
                    <input v-model="asOf" type="date" class="rounded border border-slate-300 px-2 py-0.5" @change="reload">
                </label>
                <label class="flex items-center gap-1.5 pb-1">
                    <input v-model="showArchived" type="checkbox">
                    {{ t('accounts.show_archived') }}
                </label>
                <a :href="exportUrl" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.export_csv') }}</a>
                <button
                    v-if="session.canWrite"
                    type="button"
                    class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800"
                    @click="openCreate()"
                >
                    {{ t('accounts.new') }}
                </button>
            </div>
        </header>

        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">
            {{ errorMessage(loadError) }}
            <button type="button" class="ml-2 underline" @click="reload">{{ t('common.retry') }}</button>
        </p>

        <table class="w-full border-collapse bg-white" :aria-busy="store.loading">
            <caption class="sr-only">{{ t('accounts.title') }}</caption>
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('accounts.code') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('accounts.name') }}</th>
                    <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('accounts.type') }}</th>
                    <th scope="col" class="w-40 px-2 py-1.5 text-right font-medium">{{ t('accounts.balance') }}</th>
                    <th scope="col" class="w-64 px-2 py-1.5"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <SkeletonRows v-if="!store.loaded && store.loading" :columns="5" :rows="12" />
                <tr
                    v-for="account in rows"
                    v-else
                    :key="account.id"
                    class="border-b border-slate-100 hover:bg-slate-50"
                    :class="{ 'text-slate-400': account.is_archived, 'font-medium': account.has_children }"
                >
                    <td class="px-2 py-1 font-mono">{{ account.code }}</td>
                    <td class="px-2 py-1">
                        <span class="inline-flex items-center gap-1" :style="{ paddingLeft: `${account.depth * 1.25}rem` }">
                            <button
                                v-if="account.has_children"
                                type="button"
                                class="w-4 text-slate-500"
                                :aria-expanded="!collapsed.has(account.id)"
                                :aria-label="t(collapsed.has(account.id) ? 'accounts.expand' : 'accounts.collapse', { name: account.name })"
                                @click="toggle(account)"
                            >
                                {{ collapsed.has(account.id) ? '▸' : '▾' }}
                            </button>
                            <span v-else class="w-4" />
                            <RouterLink :to="{ name: 'account-ledger', params: { id: account.id } }" class="hover:underline">
                                {{ account.name }}
                            </RouterLink>
                            <span v-if="account.is_system" class="rounded bg-slate-100 px-1 text-xs text-slate-600">{{ t('accounts.system') }}</span>
                            <span v-if="account.is_archived" class="rounded bg-slate-100 px-1 text-xs">{{ t('accounts.archived') }}</span>
                            <span v-if="account.currency" class="font-mono text-xs text-slate-500">{{ account.currency }}</span>
                        </span>
                    </td>
                    <td class="px-2 py-1 text-slate-600">{{ t(`accounts.types.${account.type}`) }}</td>
                    <td class="px-2 py-1 text-right"><MoneyText :value="account.balance" /></td>
                    <td class="px-2 py-1 text-right">
                        <span v-if="session.canWrite" class="inline-flex gap-2 text-blue-800">
                            <button type="button" class="hover:underline" @click="openEdit(account)">{{ t('common.edit') }}</button>
                            <button v-if="!account.is_archived" type="button" class="hover:underline" @click="openCreate(account.id)">
                                {{ t('accounts.actions.add_child') }}
                            </button>
                            <template v-if="!account.is_system">
                                <button v-if="account.is_archived" type="button" class="hover:underline" @click="ask('restore', account)">
                                    {{ t('accounts.actions.restore') }}
                                </button>
                                <button v-else type="button" class="hover:underline" @click="ask('archive', account)">
                                    {{ t('accounts.actions.archive') }}
                                </button>
                                <button v-if="!account.has_children" type="button" class="text-red-700 hover:underline" @click="ask('delete', account)">
                                    {{ t('accounts.actions.delete') }}
                                </button>
                            </template>
                        </span>
                    </td>
                </tr>
            </tbody>
        </table>

        <AccountFormDialog :open="formOpen" :account="editing" :parent-id="newParentId" @close="formOpen = false" @saved="formOpen = false" />

        <ConfirmDialog
            :open="pending !== null"
            :title="pendingText.title"
            :message="pendingText.message"
            :confirm-label="pendingText.confirm"
            :danger="pending?.kind === 'delete'"
            :busy="pendingBusy"
            :error="pendingError"
            @confirm="confirmPending"
            @cancel="pending = null"
        />
    </section>
</template>
