import { defineStore } from 'pinia';
import { computed, reactive, ref } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import type { PaginationMeta } from '@/lib/jsonapi';
import { parseAmount } from '@/lib/money';
import { journalApi, type ListParams } from './api';
import type { JournalEntry, JournalFilters } from './types';

function blankFilters(): JournalFilters {
    return { from: '', to: '', status: '', account: null, q: '', amountMin: '', amountMax: '' };
}

/**
 * The journal list and its filters (FR-2.4). Filters survive navigating to
 * an entry and back. Single entries are loaded by the views that show them.
 */
export const useJournalStore = defineStore('journal', () => {
    const session = useSessionStore();

    const filters = reactive<JournalFilters>(blankFilters());
    const page = ref(1);
    const entries = ref<JournalEntry[]>([]);
    const meta = ref<PaginationMeta | null>(null);
    const loading = ref(false);

    const currency = computed(() => session.activeTenant?.base_currency ?? 'USD');

    /** Amount filters that do not parse are left out rather than sent as junk. */
    function minor(text: string): number | null {
        const parsed = parseAmount(text, currency.value);

        return parsed.kind === 'amount' ? Number(parsed.minor) : null;
    }

    const params = computed<ListParams>(() => ({
        from: filters.from || null,
        to: filters.to || null,
        status: filters.status || null,
        account: filters.account,
        q: filters.q.trim() || null,
        amount_min: minor(filters.amountMin),
        amount_max: minor(filters.amountMax),
    }));

    const amountFilterInvalid = computed(
        () =>
            parseAmount(filters.amountMin, currency.value).kind === 'invalid' ||
            parseAmount(filters.amountMax, currency.value).kind === 'invalid',
    );

    async function load(nextPage = page.value): Promise<void> {
        loading.value = true;
        try {
            const result = await journalApi.list({ ...params.value, page: nextPage, per_page: 50 });
            entries.value = result.entries;
            meta.value = result.meta;
            page.value = nextPage;
        } finally {
            loading.value = false;
        }
    }

    function clearFilters(): void {
        Object.assign(filters, blankFilters());
    }

    const exportUrl = computed(() => journalApi.exportUrl(params.value));

    return { filters, page, entries, meta, loading, currency, amountFilterInvalid, exportUrl, load, clearFilters };
});
