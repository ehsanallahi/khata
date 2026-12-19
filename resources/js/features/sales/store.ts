import { defineStore } from 'pinia';
import { computed, reactive, ref } from 'vue';
import { blankDocumentFilters, createListState, documentParams } from '@/features/documents/listState';
import type { DocumentFilters } from '@/features/documents/types';
import type { ComboboxOption } from '@/ui/combobox';
import { creditNotesApi, customersApi, invoicesApi } from './api';
import type { CreditNote, Customer, Invoice } from './types';

/**
 * Sales (FR-3): the invoice, credit note and customer lists with their
 * filters, and the active customers for pickers. Documents themselves are
 * loaded by the views that show them; every status and amount is the
 * server's answer, never patched here.
 */
export const useSalesStore = defineStore('sales', () => {
    const invoices = reactive(createListState<Invoice, DocumentFilters>(blankDocumentFilters, invoicesApi.list, documentParams));
    const creditNotes = reactive(createListState<CreditNote, DocumentFilters>(blankDocumentFilters, creditNotesApi.list, documentParams));
    const customers = reactive(
        createListState<Customer, { q: string; archived: boolean }>(
            () => ({ q: '', archived: false }),
            customersApi.list,
            (filters) => ({ q: filters.q.trim() || null, archived: filters.archived ? null : 0, sort: 'name' }),
        ),
    );

    // Pickers: the active customers, one page of 200. Beyond that the picker
    // would need server-side search (noted in docs/phase-4-review.md).
    const pickerCustomers = ref<Customer[]>([]);
    const pickerLoaded = ref(false);

    async function loadPicker(): Promise<void> {
        const result = await customersApi.list({ archived: 0, per_page: 200, sort: 'name' });
        pickerCustomers.value = result.items;
        pickerLoaded.value = true;
    }

    async function ensurePicker(): Promise<void> {
        if (!pickerLoaded.value) {
            await loadPicker();
        }
    }

    const customerOptions = computed<ComboboxOption[]>(() =>
        pickerCustomers.value.map((customer) => ({
            id: customer.id,
            label: customer.name,
            hint: customer.currency,
            search: `${customer.name} ${customer.email ?? ''}`.toLowerCase(),
        })),
    );

    /** After a customer is created or changed, pickers see it next time. */
    function invalidatePicker(): void {
        pickerLoaded.value = false;
    }

    return { invoices, creditNotes, customers, pickerCustomers, customerOptions, ensurePicker, invalidatePicker };
});
