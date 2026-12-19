<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import AuditTrail from '@/features/audit/AuditTrail.vue';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { formatDate, formatDateTime, todayIn } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import MoneyText from '@/ui/MoneyText.vue';
import { journalApi } from './api';
import type { JournalEntry } from './types';

/**
 * One entry (FR-2.2, FR-2.3, FR-2.5). A draft can be edited, posted or
 * deleted. A posted entry offers one action: reverse.
 */
const props = defineProps<{ id: number }>();

const router = useRouter();
const session = useSessionStore();
const timezone = computed(() => session.activeTenant?.timezone ?? 'UTC');

const entry = ref<JournalEntry | null>(null);
const loadError = ref<unknown>(null);
const historyKey = ref(0);

type Action = 'post' | 'delete' | 'reverse';
const action = ref<Action | null>(null);
const busy = ref(false);
const actionError = ref<string | null>(null);
const reverseDate = ref('');
const reverseDescription = ref('');
let actionKey = newIdempotencyKey();

async function load(): Promise<void> {
    loadError.value = null;
    try {
        entry.value = await journalApi.get(props.id);
    } catch (caught) {
        loadError.value = caught;
    }
}

watch(() => props.id, load, { immediate: true });

function open(kind: Action): void {
    action.value = kind;
    actionError.value = null;
    actionKey = newIdempotencyKey();
    if (kind === 'reverse') {
        reverseDate.value = todayIn(timezone.value);
        reverseDescription.value = '';
    }
}

const dialog = computed(() => {
    const current = entry.value;
    const kind = action.value;
    if (current === null || kind === null) {
        return { title: '', message: '', confirm: '' };
    }
    const number = current.entry_number === null ? '' : `#${current.entry_number}`;

    return {
        title: t(`journal.confirm.${kind}_title`),
        message: t(`journal.confirm.${kind}_message`, { number, date: current.entry_date, description: current.description }),
        confirm: t(`journal.actions.${kind}`),
    };
});

async function confirm(): Promise<void> {
    const current = entry.value;
    if (current === null || action.value === null) {
        return;
    }

    busy.value = true;
    actionError.value = null;
    try {
        if (action.value === 'post') {
            entry.value = await journalApi.post(current.id, { idempotencyKey: actionKey });
        } else if (action.value === 'delete') {
            await journalApi.remove(current.id, { idempotencyKey: actionKey });
            action.value = null;
            await router.push({ name: 'journal' });
            return;
        } else {
            const reversal = await journalApi.reverse(
                current.id,
                { date: reverseDate.value, description: reverseDescription.value.trim() || null },
                { idempotencyKey: actionKey },
            );
            action.value = null;
            await router.push({ name: 'journal-entry', params: { id: reversal.id } });
            return;
        }
        action.value = null;
        historyKey.value++;
    } catch (caught) {
        actionError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

const canReverse = computed(
    () => session.canWrite && entry.value?.status === 'posted' && entry.value.reversed_by_entry_id === null,
);
</script>

<template>
    <section class="space-y-4">
        <RouterLink :to="{ name: 'journal' }" class="text-blue-800 hover:underline">{{ t('journal.title') }}</RouterLink>

        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>

        <div v-if="entry === null && loadError === null" class="h-48 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <template v-if="entry !== null">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <h1 class="flex items-center gap-2 text-lg font-semibold">
                        <span>{{ entry.entry_number === null ? t('journal.draft') : t('journal.entry_number', { number: entry.entry_number }) }}</span>
                        <span
                            class="rounded px-1.5 text-xs font-medium"
                            :class="entry.status === 'posted' ? 'bg-green-100 text-green-900' : 'bg-amber-100 text-amber-900'"
                        >
                            {{ t(`journal.status.${entry.status}`) }}
                        </span>
                        <span v-if="entry.reversed_by_entry_id !== null" class="rounded bg-slate-200 px-1.5 text-xs font-medium">{{ t('journal.reversed') }}</span>
                    </h1>
                    <p>{{ entry.description }}</p>
                </div>
                <div v-if="session.canWrite" class="flex gap-2">
                    <template v-if="entry.status === 'draft'">
                        <RouterLink :to="{ name: 'journal-edit', params: { id: entry.id } }" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">
                            {{ t('common.edit') }}
                        </RouterLink>
                        <button type="button" class="rounded border border-red-300 px-3 py-1 text-red-800 hover:bg-red-50" @click="open('delete')">
                            {{ t('journal.actions.delete') }}
                        </button>
                        <button type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="open('post')">
                            {{ t('journal.actions.post') }}
                        </button>
                    </template>
                    <button v-else-if="canReverse" type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" @click="open('reverse')">
                        {{ t('journal.actions.reverse') }}
                    </button>
                </div>
            </header>

            <dl class="grid max-w-3xl grid-cols-[9rem_1fr] gap-x-4 gap-y-1">
                <dt class="text-slate-600">{{ t('journal.date') }}</dt>
                <dd>{{ formatDate(entry.entry_date) }}</dd>
                <template v-if="entry.reference">
                    <dt class="text-slate-600">{{ t('journal.reference') }}</dt>
                    <dd>{{ entry.reference }}</dd>
                </template>
                <dt class="text-slate-600">{{ t('journal.source') }}</dt>
                <dd>{{ entry.source.type === 'manual' ? t('journal.source_manual') : entry.source.label }}</dd>
                <template v-if="entry.posted_at">
                    <dt class="text-slate-600">{{ t('journal.posted_at') }}</dt>
                    <dd>{{ formatDateTime(entry.posted_at, timezone) }}</dd>
                </template>
                <template v-if="entry.reverses_entry_id !== null">
                    <dt class="text-slate-600">{{ t('journal.reverses') }}</dt>
                    <dd>
                        <RouterLink :to="{ name: 'journal-entry', params: { id: entry.reverses_entry_id } }" class="text-blue-800 hover:underline">
                            {{ t('journal.view_entry') }}
                        </RouterLink>
                    </dd>
                </template>
                <template v-if="entry.reversed_by_entry_id !== null">
                    <dt class="text-slate-600">{{ t('journal.reversed_by') }}</dt>
                    <dd>
                        <RouterLink :to="{ name: 'journal-entry', params: { id: entry.reversed_by_entry_id } }" class="text-blue-800 hover:underline">
                            {{ t('journal.view_entry') }}
                        </RouterLink>
                    </dd>
                </template>
            </dl>

            <table class="w-full border-collapse bg-white">
                <caption class="sr-only">{{ t('journal.lines') }}</caption>
                <thead class="border-b border-slate-300 text-left text-slate-600">
                    <tr>
                        <th scope="col" class="w-10 px-2 py-1.5 text-right font-medium">#</th>
                        <th scope="col" class="px-2 py-1.5 font-medium">{{ t('journal.account') }}</th>
                        <th scope="col" class="px-2 py-1.5 font-medium">{{ t('journal.memo') }}</th>
                        <th scope="col" class="w-40 px-2 py-1.5 text-right font-medium">{{ t('journal.debit') }}</th>
                        <th scope="col" class="w-40 px-2 py-1.5 text-right font-medium">{{ t('journal.credit') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in entry.lines" :key="line.line_number" class="border-b border-slate-100">
                        <td class="px-2 py-1 text-right text-slate-400 tabular">{{ line.line_number }}</td>
                        <td class="px-2 py-1">
                            <RouterLink :to="{ name: 'account-ledger', params: { id: line.account.id } }" class="hover:underline">
                                <span class="font-mono">{{ line.account.code }}</span> · {{ line.account.name }}
                            </RouterLink>
                        </td>
                        <td class="px-2 py-1 text-slate-600">{{ line.memo }}</td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="line.debit" blank-zero /></td>
                        <td class="px-2 py-1 text-right"><MoneyText :value="line.credit" blank-zero /></td>
                    </tr>
                </tbody>
                <tfoot class="font-medium">
                    <tr>
                        <td colspan="3" class="px-2 py-1.5 text-right">{{ t('journal.totals') }}</td>
                        <td class="px-2 py-1.5 text-right"><MoneyText :value="entry.total_debit" /></td>
                        <td class="px-2 py-1.5 text-right"><MoneyText :value="entry.total_credit" /></td>
                    </tr>
                </tfoot>
            </table>

            <AuditTrail :id="entry.id" type="journal-entries" :refresh-key="historyKey" />
        </template>

        <ConfirmDialog
            :open="action !== null"
            :title="dialog.title"
            :message="dialog.message"
            :confirm-label="dialog.confirm"
            :danger="action === 'delete'"
            :busy="busy"
            :error="actionError"
            @confirm="confirm"
            @cancel="action = null"
        >
            <div v-if="action === 'reverse'" class="grid grid-cols-[8rem_1fr] items-center gap-x-3 gap-y-2">
                <label for="reverse-date">{{ t('journal.reverse_date') }}</label>
                <input id="reverse-date" v-model="reverseDate" type="date" required class="rounded border border-slate-300 px-2 py-1">
                <label for="reverse-description">{{ t('journal.description') }}</label>
                <input
                    id="reverse-description"
                    v-model="reverseDescription"
                    maxlength="1000"
                    :placeholder="t('journal.reverse_description_placeholder')"
                    class="rounded border border-slate-300 px-2 py-1"
                >
            </div>
        </ConfirmDialog>
    </section>
</template>
