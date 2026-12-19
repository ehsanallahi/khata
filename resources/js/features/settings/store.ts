import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { api, type WriteOptions } from '@/lib/api';
import { toRecord, type Document, type PaginatedDocument } from '@/lib/jsonapi';
import type {
    BankAccount,
    BankAccountInput,
    BankAccountResource,
    ExchangeRate,
    ExchangeRateInput,
    ExchangeRateResource,
    Period,
    PeriodAction,
    PeriodResource,
    TaxRate,
    TaxRateInput,
    TaxRateResource,
} from './types';

function toPeriod(resource: PeriodResource): Period {
    return { id: Number(resource.id), ...resource.attributes };
}

/**
 * Settings: accounting periods (FR-8.1) and the reference data documents
 * use: tax rates, bank accounts and exchange rates. A period's status is the
 * server's answer after each transition, never set locally. Reference lists
 * are small (one page) and reloaded after every write.
 */
export const useSettingsStore = defineStore('settings', () => {
    const periods = ref<Period[]>([]);
    const loading = ref(false);
    const loaded = ref(false);

    /** Periods grouped by fiscal year, newest year first. */
    const years = computed(() => {
        const groups = new Map<number, { id: number; startsOn: string; endsOn: string; closed: boolean; closingEntryId: number | null; periods: Period[] }>();
        for (const period of periods.value) {
            const year = period.fiscal_year;
            const group = groups.get(year.id) ?? {
                id: year.id,
                startsOn: year.starts_on,
                endsOn: year.ends_on,
                closed: year.status === 'closed',
                closingEntryId: year.closing_entry_id,
                periods: [],
            };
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

    /**
     * §3: revalue open foreign balances at the period end. Resolves to the
     * revaluation entry's id, or null when nothing foreign was open (204).
     * December's reversal may open the next year, so periods reload.
     */
    async function revalue(period: Period, options?: WriteOptions): Promise<number | null> {
        const document = await api.post<Document<{ id: string; type: 'journal-entries'; attributes: Record<string, unknown> }> | undefined>(
            `/periods/${period.id}/revalue`,
            undefined,
            options,
        );
        await loadPeriods();

        return document === undefined ? null : Number(document.data.id);
    }

    /** FR-8.2: closes every period of the year and opens the next, so reload them all. */
    async function closeYear(yearId: number, options?: WriteOptions): Promise<void> {
        await api.post(`/fiscal-years/${yearId}/close`, undefined, options);
        await loadPeriods();
    }

    const taxRates = ref<TaxRate[]>([]);
    const bankAccounts = ref<BankAccount[]>([]);
    const exchangeRates = ref<ExchangeRate[]>([]);
    const referenceLoaded = ref(false);
    let referenceRequest: Promise<void> | null = null;

    const activeTaxRates = computed(() => taxRates.value.filter((rate) => !rate.is_archived));
    const activeBankAccounts = computed(() => bankAccounts.value.filter((bank) => !bank.is_archived));

    async function loadTaxRates(): Promise<void> {
        const document = await api.get<PaginatedDocument<TaxRateResource>>('/tax-rates?per_page=200');
        taxRates.value = document.data.map(toRecord);
    }

    async function loadBankAccounts(): Promise<void> {
        const document = await api.get<PaginatedDocument<BankAccountResource>>('/bank-accounts?per_page=200');
        bankAccounts.value = document.data.map(toRecord);
    }

    async function loadExchangeRates(): Promise<void> {
        const document = await api.get<PaginatedDocument<ExchangeRateResource>>('/exchange-rates?per_page=200&sort=-date');
        exchangeRates.value = document.data.map(toRecord);
    }

    /** Tax rates and bank accounts, once per session; concurrent callers share the request. */
    async function ensureReference(): Promise<void> {
        if (referenceLoaded.value) {
            return;
        }
        referenceRequest ??= Promise.all([loadTaxRates(), loadBankAccounts()])
            .then(() => {
                referenceLoaded.value = true;
            })
            .finally(() => {
                referenceRequest = null;
            });
        await referenceRequest;
    }

    async function saveTaxRate(id: number | null, input: Partial<TaxRateInput>, options?: WriteOptions): Promise<void> {
        await (id === null ? api.post('/tax-rates', input, options) : api.patch(`/tax-rates/${id}`, input, options));
        await loadTaxRates();
    }

    async function saveBankAccount(id: number | null, input: Partial<BankAccountInput>, options?: WriteOptions): Promise<void> {
        await (id === null ? api.post('/bank-accounts', input, options) : api.patch(`/bank-accounts/${id}`, input, options));
        await loadBankAccounts();
    }

    async function recordExchangeRate(input: ExchangeRateInput, options?: WriteOptions): Promise<void> {
        await api.post('/exchange-rates', input, options);
        await loadExchangeRates();
    }

    /** The latest recorded rate for a currency on or before a date, if any. */
    function rateOn(currency: string, date: string): ExchangeRate | null {
        return exchangeRates.value.find((rate) => rate.base === currency && rate.rate_date <= date) ?? null;
    }

    return {
        periods,
        years,
        loading,
        loaded,
        loadPeriods,
        closeYear,
        revalue,
        transition,
        taxRates,
        activeTaxRates,
        bankAccounts,
        activeBankAccounts,
        exchangeRates,
        loadTaxRates,
        loadBankAccounts,
        loadExchangeRates,
        ensureReference,
        saveTaxRate,
        saveBankAccount,
        recordExchangeRate,
        rateOn,
    };
});
