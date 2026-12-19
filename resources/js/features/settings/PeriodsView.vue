<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { formatDate, formatMonth, todayIn } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { useSettingsStore } from './store';
import type { Period, PeriodAction } from './types';

/**
 * FR-8.1 month-end: close a period to stop postings into it. Owners can
 * reopen a closed period, or lock it — permanently (FR-8.4 role split).
 * FR-8.2: an owner closes a whole year, moving its result to retained
 * earnings; a closed year's periods cannot reopen.
 */
const store = useSettingsStore();
const session = useSessionStore();
const loadError = ref<unknown>(null);

const pending = ref<{ period: Period; action: PeriodAction } | null>(null);
const busy = ref(false);
const actionError = ref<string | null>(null);
let actionKey = newIdempotencyKey();

onMounted(async () => {
    try {
        await Promise.all([store.loadPeriods(), store.loadExchangeRates()]);
    } catch (caught) {
        loadError.value = caught;
    }
});

// Revaluation only matters once a foreign currency is in use, and only at a
// period end that has arrived; a year closes only once its last day has passed.
const today = computed(() => todayIn(session.activeTenant?.timezone ?? 'UTC'));
const canRevalue = computed(() => session.canWrite && store.exchangeRates.length > 0);
const revaluable = (period: Period): boolean => canRevalue.value && period.status === 'open' && period.ends_on <= today.value;
const closable = (year: { closed: boolean; endsOn: string }): boolean => !year.closed && session.isOwner && year.endsOn < today.value;
const pendingRevalue = ref<Period | null>(null);
const revalueError = ref<string | null>(null);
const notice = ref<{ text: string; entryId: number | null } | null>(null);
let revalueKey = newIdempotencyKey();

function askRevalue(period: Period): void {
    pendingRevalue.value = period;
    revalueError.value = null;
    notice.value = null;
    revalueKey = newIdempotencyKey();
}

async function confirmRevalue(): Promise<void> {
    const period = pendingRevalue.value;
    if (period === null) {
        return;
    }
    busy.value = true;
    revalueError.value = null;
    try {
        const entryId = await store.revalue(period, { idempotencyKey: revalueKey });
        const month = formatMonth(period.starts_on);
        notice.value = entryId === null
            ? { text: t('periods.revalue.nothing', { month }), entryId: null }
            : { text: t('periods.revalue.posted', { month }), entryId };
        pendingRevalue.value = null;
    } catch (caught) {
        revalueError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

function allowed(period: Period): PeriodAction[] {
    const actions: PeriodAction[] = [];
    if (period.status === 'open' && session.canWrite) {
        actions.push('close');
    }
    if (period.status === 'closed' && session.isOwner && period.fiscal_year.status !== 'closed') {
        actions.push('reopen');
    }
    if (period.status !== 'locked' && session.isOwner) {
        actions.push('lock');
    }

    return actions;
}

function ask(period: Period, action: PeriodAction): void {
    pending.value = { period, action };
    actionError.value = null;
    actionKey = newIdempotencyKey();
}

const dialog = computed(() => {
    if (pending.value === null) {
        return { title: '', message: '', confirm: '' };
    }
    const { period, action } = pending.value;
    const month = formatMonth(period.starts_on);

    return {
        title: t(`periods.confirm.${action}_title`, { month }),
        message: t(`periods.confirm.${action}_message`, { month }),
        confirm: t(`periods.actions.${action}`),
    };
});

async function confirm(): Promise<void> {
    if (pending.value === null) {
        return;
    }
    busy.value = true;
    actionError.value = null;
    try {
        await store.transition(pending.value.period, pending.value.action, { idempotencyKey: actionKey });
        pending.value = null;
    } catch (caught) {
        actionError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

const pendingYear = ref<{ id: number; from: string; to: string } | null>(null);
const yearError = ref<string | null>(null);
let yearKey = newIdempotencyKey();

function askCloseYear(year: { id: number; startsOn: string; endsOn: string }): void {
    pendingYear.value = { id: year.id, from: formatDate(year.startsOn), to: formatDate(year.endsOn) };
    yearError.value = null;
    yearKey = newIdempotencyKey();
}

async function confirmCloseYear(): Promise<void> {
    if (pendingYear.value === null) {
        return;
    }
    busy.value = true;
    yearError.value = null;
    try {
        await store.closeYear(pendingYear.value.id, { idempotencyKey: yearKey });
        pendingYear.value = null;
    } catch (caught) {
        yearError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

const statusClass: Record<Period['status'], string> = {
    open: 'bg-green-100 text-green-900',
    closed: 'bg-amber-100 text-amber-900',
    locked: 'bg-slate-200 text-slate-800',
};
</script>

<template>
    <section class="max-w-3xl space-y-3">
        <h1 class="text-lg font-semibold">{{ t('periods.title') }}</h1>
        <p class="text-slate-600">{{ t('periods.help') }}</p>

        <p v-if="notice !== null" role="status" class="rounded border border-green-300 bg-green-50 px-3 py-2 text-green-900">
            {{ notice.text }}
            <RouterLink v-if="notice.entryId !== null" :to="{ name: 'journal-entry', params: { id: notice.entryId } }" class="ml-1 text-blue-800 hover:underline">{{ t('journal.view_entry') }}</RouterLink>
        </p>
        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>

        <table v-if="!store.loaded" class="w-full bg-white"><tbody><SkeletonRows :columns="4" :rows="12" /></tbody></table>

        <table v-for="year in store.years" :key="year.id" class="w-full border-collapse bg-white">
            <caption class="py-1 text-left">
                <span class="flex items-center justify-between gap-3">
                    <span class="font-semibold">
                        {{ t('periods.fiscal_year', { from: formatDate(year.startsOn), to: formatDate(year.endsOn) }) }}
                        <span v-if="year.closed" class="ml-2 rounded bg-slate-200 px-1.5 text-xs font-medium text-slate-800">{{ t('periods.year.closed') }}</span>
                    </span>
                    <RouterLink v-if="year.closingEntryId !== null" :to="{ name: 'journal-entry', params: { id: year.closingEntryId } }" class="text-blue-800 hover:underline">
                        {{ t('periods.year.closing_entry') }}
                    </RouterLink>
                    <button v-else-if="closable(year)" type="button" class="text-red-700 hover:underline" @click="askCloseYear(year)">
                        {{ t('periods.year.close') }}
                    </button>
                </span>
            </caption>
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('periods.period') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('periods.dates') }}</th>
                    <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('periods.status_label') }}</th>
                    <th scope="col" class="w-56 px-2 py-1.5"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="period in year.periods" :key="period.id" class="border-b border-slate-100">
                    <td class="px-2 py-1 font-medium">{{ formatMonth(period.starts_on) }}</td>
                    <td class="px-2 py-1 text-slate-600">{{ formatDate(period.starts_on) }} – {{ formatDate(period.ends_on) }}</td>
                    <td class="px-2 py-1">
                        <span class="rounded px-1.5 text-xs font-medium" :class="statusClass[period.status]">{{ t(`periods.status.${period.status}`) }}</span>
                    </td>
                    <td class="px-2 py-1 text-right">
                        <span class="inline-flex gap-3">
                            <button v-if="revaluable(period)" type="button" class="text-blue-800 hover:underline" @click="askRevalue(period)">
                                {{ t('periods.revalue.action') }}
                            </button>
                            <button
                                v-for="action in allowed(period)"
                                :key="action"
                                type="button"
                                class="hover:underline"
                                :class="action === 'lock' ? 'text-red-700' : 'text-blue-800'"
                                @click="ask(period, action)"
                            >
                                {{ t(`periods.actions.${action}`) }}
                            </button>
                        </span>
                    </td>
                </tr>
            </tbody>
        </table>

        <ConfirmDialog
            :open="pending !== null"
            :title="dialog.title"
            :message="dialog.message"
            :confirm-label="dialog.confirm"
            :danger="pending?.action === 'lock'"
            :busy="busy"
            :error="actionError"
            @confirm="confirm"
            @cancel="pending = null"
        />
        <ConfirmDialog
            :open="pendingRevalue !== null"
            :title="t('periods.revalue.confirm_title', { month: pendingRevalue === null ? '' : formatMonth(pendingRevalue.starts_on) })"
            :message="t('periods.revalue.confirm_message')"
            :confirm-label="t('periods.revalue.action')"
            :busy="busy"
            :error="revalueError"
            @confirm="confirmRevalue"
            @cancel="pendingRevalue = null"
        />
        <ConfirmDialog
            :open="pendingYear !== null"
            :title="t('periods.year.confirm_title', { from: pendingYear?.from ?? '', to: pendingYear?.to ?? '' })"
            :message="t('periods.year.confirm_message')"
            :confirm-label="t('periods.year.close')"
            danger
            :busy="busy"
            :error="yearError"
            @confirm="confirmCloseYear"
            @cancel="pendingYear = null"
        />
    </section>
</template>
