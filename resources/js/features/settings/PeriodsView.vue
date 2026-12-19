<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { formatDate, formatMonth } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { useSettingsStore } from './store';
import type { Period, PeriodAction } from './types';

/**
 * FR-8.1 month-end: close a period to stop postings into it. Owners can
 * reopen a closed period, or lock it — permanently (FR-8.4 role split).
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
        await store.loadPeriods();
    } catch (caught) {
        loadError.value = caught;
    }
});

function allowed(period: Period): PeriodAction[] {
    const actions: PeriodAction[] = [];
    if (period.status === 'open' && session.canWrite) {
        actions.push('close');
    }
    if (period.status === 'closed' && session.isOwner) {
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

        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>

        <table v-if="!store.loaded" class="w-full bg-white"><tbody><SkeletonRows :columns="4" :rows="12" /></tbody></table>

        <table v-for="year in store.years" :key="year.id" class="w-full border-collapse bg-white">
            <caption class="py-1 text-left font-semibold">
                {{ t('periods.fiscal_year', { from: formatDate(year.startsOn), to: formatDate(year.endsOn) }) }}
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
    </section>
</template>
