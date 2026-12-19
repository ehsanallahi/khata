import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { api, BASE_URL } from '@/lib/api';
import { queryString, type Document } from '@/lib/jsonapi';
import type { TrialBalanceAttributes, TrialBalanceResource } from './types';

/**
 * Reports. Phase 3 has the trial balance; the shared report viewer shell
 * with comparatives and drill-through panels is phase 6 (SRS §8).
 */
export const useReportsStore = defineStore('reports', () => {
    const from = ref('');
    const to = ref('');
    const trialBalance = ref<TrialBalanceAttributes | null>(null);
    const loading = ref(false);

    const params = computed(() => ({ from: from.value || null, to: to.value || null }));

    async function loadTrialBalance(): Promise<void> {
        loading.value = true;
        try {
            const document = await api.get<Document<TrialBalanceResource>>(`/reports/trial-balance${queryString(params.value)}`);
            trialBalance.value = document.data.attributes;
        } finally {
            loading.value = false;
        }
    }

    const exportUrl = computed(() => `${BASE_URL}/reports/trial-balance${queryString({ ...params.value, export: 'csv' })}`);

    return { from, to, trialBalance, loading, exportUrl, loadTrialBalance };
});
