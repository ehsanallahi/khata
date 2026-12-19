import { reactive, ref, type Ref, type UnwrapNestedRefs } from 'vue';
import type { PaginationMeta } from '@/lib/jsonapi';
import type { DocumentFilters } from './types';

export type ListParams = Record<string, string | number | null>;

export interface ListState<T, F extends object> {
    filters: UnwrapNestedRefs<F>;
    items: Ref<T[]>;
    meta: Ref<PaginationMeta | null>;
    page: Ref<number>;
    loading: Ref<boolean>;
    load: (page?: number) => Promise<void>;
    reset: () => void;
}

/**
 * A paginated list with filters, for a feature store to hold so the filters
 * survive navigating to a record and back. Only the latest request's answer
 * is kept: typing in a filter cannot let a slow earlier response win.
 */
export function createListState<T, F extends object>(
    blank: () => F,
    fetch: (params: ListParams) => Promise<{ items: T[]; meta: PaginationMeta }>,
    toParams: (filters: UnwrapNestedRefs<F>) => ListParams,
    perPage = 50,
): ListState<T, F> {
    const filters = reactive(blank()) as UnwrapNestedRefs<F>;
    const items = ref<T[]>([]) as Ref<T[]>;
    const meta = ref<PaginationMeta | null>(null);
    const page = ref(1);
    const loading = ref(false);
    let request = 0;

    async function load(next = page.value): Promise<void> {
        const mine = ++request;
        loading.value = true;
        try {
            const result = await fetch({ ...toParams(filters), page: next, per_page: perPage });
            if (mine === request) {
                items.value = result.items;
                meta.value = result.meta;
                page.value = next;
            }
        } finally {
            if (mine === request) {
                loading.value = false;
            }
        }
    }

    function reset(): void {
        Object.assign(filters, blank());
    }

    return { filters, items, meta, page, loading, load, reset };
}

export function blankDocumentFilters(): DocumentFilters {
    return { status: '', partyId: null, from: '', to: '', q: '' };
}

/** Document list filters as the API's ListDocumentsRequest takes them. */
export function documentParams(filters: DocumentFilters): ListParams {
    return {
        status: filters.status || null,
        party_id: filters.partyId,
        from: filters.from || null,
        to: filters.to || null,
        q: filters.q.trim() || null,
    };
}
