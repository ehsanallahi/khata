import { defineStore } from 'pinia';
import { computed, reactive, ref } from 'vue';
import { blankDocumentFilters, createListState, documentParams } from '@/features/documents/listState';
import type { DocumentFilters } from '@/features/documents/types';
import type { ComboboxOption } from '@/ui/combobox';
import { billsApi, expensesApi, vendorsApi } from './api';
import type { Bill, Expense, Vendor } from './types';

/**
 * Purchases (FR-4): bill, expense and vendor lists with their filters, and
 * the active vendors for pickers. Statuses and amounts are the server's.
 */
export const usePurchasesStore = defineStore('purchases', () => {
    const bills = reactive(createListState<Bill, DocumentFilters>(blankDocumentFilters, billsApi.list, documentParams));
    const expenses = reactive(createListState<Expense, DocumentFilters>(blankDocumentFilters, expensesApi.list, documentParams));
    const vendors = reactive(
        createListState<Vendor, { q: string; archived: boolean }>(
            () => ({ q: '', archived: false }),
            vendorsApi.list,
            (filters) => ({ q: filters.q.trim() || null, archived: filters.archived ? null : 0, sort: 'name' }),
        ),
    );

    const pickerVendors = ref<Vendor[]>([]);
    const pickerLoaded = ref(false);

    async function ensurePicker(): Promise<void> {
        if (!pickerLoaded.value) {
            const result = await vendorsApi.list({ archived: 0, per_page: 200, sort: 'name' });
            pickerVendors.value = result.items;
            pickerLoaded.value = true;
        }
    }

    const vendorOptions = computed<ComboboxOption[]>(() =>
        pickerVendors.value.map((vendor) => ({
            id: vendor.id,
            label: vendor.name,
            hint: vendor.currency,
            search: `${vendor.name} ${vendor.email ?? ''}`.toLowerCase(),
        })),
    );

    function invalidatePicker(): void {
        pickerLoaded.value = false;
    }

    return { bills, expenses, vendors, pickerVendors, vendorOptions, ensurePicker, invalidatePicker };
});
