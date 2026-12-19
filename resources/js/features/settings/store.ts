import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { api, type WriteOptions } from '@/lib/api';
import type { Document, PaginatedDocument } from '@/lib/jsonapi';
import type { Period, PeriodAction, PeriodResource } from './types';

function toPeriod(resource: PeriodResource): Period {
    return { id: Number(resource.id), ...resource.attributes };
}

/**
 * Settings: accounting periods (FR-8.1). A period's status is the server's
 * answer after each transition, never set locally.
 */
export const useSettingsStore = defineStore('settings', () => {
    const periods = ref<Period[]>([]);
    const loading = ref(false);
    const loaded = ref(false);

    /** Periods grouped by fiscal year, newest year first. */
    const years = computed(() => {
        const groups = new Map<number, { id: number; startsOn: string; endsOn: string; periods: Period[] }>();
        for (const period of periods.value) {
            const year = period.fiscal_year;
            const group = groups.get(year.id) ?? { id: year.id, startsOn: year.starts_on, endsOn: year.ends_on, periods: [] };
            group.periods.push(period);
            groups.set(year.id, group);
        }

        return [...groups.values()].sort((a, b) => b.startsOn.localeCompare(a.startsOn));
    });

    async function loadPeriods(): Promise<void> {
        loading.value = true;
        try {
            // A few years of months fit in one page of 200.
            const document = await api.get<PaginatedDocument<PeriodResource>>('/periods?per_page=200&sort=starts_on');
            periods.value = document.data.map(toPeriod);
            loaded.value = true;
        } finally {
            loading.value = false;
        }
    }

    async function transition(period: Period, action: PeriodAction, options?: WriteOptions): Promise<void> {
        const updated = toPeriod((await api.post<Document<PeriodResource>>(`/periods/${period.id}/${action}`, undefined, options)).data);
        periods.value = periods.value.map((existing) => (existing.id === updated.id ? updated : existing));
    }

    return { periods, years, loading, loaded, loadPeriods, transition };
});
