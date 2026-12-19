import { defineStore } from 'pinia';
import { reactive } from 'vue';
import { createListState } from '@/features/documents/listState';
import { paymentsApi } from './api';
import type { Payment, PaymentFilters } from './types';

/**
 * Payments (FR-5): the list and its filters. Recording, allocating and
 * reversing wait for the server (SRS §8 Behaviour) and reload what they show.
 */
export const usePaymentsStore = defineStore('payments', () => {
    const list = reactive(
        createListState<Payment, PaymentFilters>(
            () => ({ direction: '', status: '', from: '', to: '', q: '' }),
            paymentsApi.list,
            (filters) => ({
                direction: filters.direction || null,
                status: filters.status || null,
                from: filters.from || null,
                to: filters.to || null,
                q: filters.q.trim() || null,
            }),
        ),
    );

    return { list };
});
