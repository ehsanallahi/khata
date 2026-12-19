import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { api, BASE_URL } from '@/lib/api';
import { queryString, type Document } from '@/lib/jsonapi';
import type {
    AgedReportAttributes,
    BalanceSheetAttributes,
    CompareMode,
    GeneralLedgerAttributes,
    ProfitLossAttributes,
    TaxSummaryAttributes,
    TrialBalanceAttributes,
    TrialBalanceResource,
} from './types';

/**
 * Reports (FR-7): Trial Balance, Profit & Loss, Balance Sheet, General Ledger,
 * Aged Receivables/Payables, and Tax Summary.
 */
export const useReportsStore = defineStore('reports', () => {
    const from = ref('');
    const to = ref('');
    const asOf = ref('');
    const compare = ref<CompareMode>('');
    const trialBalance = ref<TrialBalanceAttributes | null>(null);
    const profitLoss = ref<ProfitLossAttributes | null>(null);
    const balanceSheet = ref<BalanceSheetAttributes | null>(null);
    const generalLedger = ref<GeneralLedgerAttributes | null>(null);
    const agedReport = ref<AgedReportAttributes | null>(null);
    const taxSummary = ref<TaxSummaryAttributes | null>(null);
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

    async function loadProfitLoss(): Promise<void> {
        loading.value = true;
        try {
            const doc = await api.get<Document<{ id: string; attributes: ProfitLossAttributes }>>(
                `/reports/profit-loss${queryString({ ...params.value, compare: compare.value || null })}`,
            );
            profitLoss.value = doc.data.attributes;
        } finally {
            loading.value = false;
        }
    }

    async function loadBalanceSheet(): Promise<void> {
        loading.value = true;
        try {
            const doc = await api.get<Document<{ id: string; attributes: BalanceSheetAttributes }>>(
                `/reports/balance-sheet${queryString({ as_of: asOf.value || null, compare: compare.value || null })}`,
            );
            balanceSheet.value = doc.data.attributes;
        } finally {
            loading.value = false;
        }
    }

    async function loadGeneralLedger(accountId: number | null, page = 1): Promise<void> {
        loading.value = true;
        try {
            const doc = await api.get<Document<{ id: string; attributes: GeneralLedgerAttributes }>>(
                `/reports/general-ledger${queryString({ account_id: accountId, ...params.value, page })}`,
            );
            generalLedger.value = doc.data.attributes;
        } finally {
            loading.value = false;
        }
    }

    async function loadAged(kind: 'receivables' | 'payables'): Promise<void> {
        loading.value = true;
        try {
            const endpoint = kind === 'receivables' ? '/reports/aged-receivables' : '/reports/aged-payables';
            const doc = await api.get<Document<{ id: string; attributes: AgedReportAttributes }>>(
                `${endpoint}${queryString({ as_of: asOf.value || null })}`,
            );
            agedReport.value = doc.data.attributes;
        } finally {
            loading.value = false;
        }
    }

    async function loadTaxSummary(): Promise<void> {
        loading.value = true;
        try {
            const doc = await api.get<Document<{ id: string; attributes: TaxSummaryAttributes }>>(
                `/reports/tax-summary${queryString(params.value)}`,
            );
            taxSummary.value = doc.data.attributes;
        } finally {
            loading.value = false;
        }
    }

    const exportUrl = computed(() => `${BASE_URL}/reports/trial-balance${queryString({ ...params.value, export: 'csv' })}`);
    const exportPdfUrl = computed(() => `${BASE_URL}/reports/trial-balance${queryString({ ...params.value, export: 'pdf' })}`);

    function reportExportUrl(
        path: string,
        format: 'csv' | 'pdf',
        extra: Record<string, string | number | null> = {},
    ): string {
        return `${BASE_URL}${path}${queryString({ ...extra, export: format })}`;
    }

    return {
        from,
        to,
        asOf,
        compare,
        trialBalance,
        profitLoss,
        balanceSheet,
        generalLedger,
        agedReport,
        taxSummary,
        loading,
        exportUrl,
        exportPdfUrl,
        reportExportUrl,
        loadTrialBalance,
        loadProfitLoss,
        loadBalanceSheet,
        loadGeneralLedger,
        loadAged,
        loadTaxSummary,
    };
});
