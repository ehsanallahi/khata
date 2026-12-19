<script setup lang="ts">
import StatusBadge from '@/features/documents/StatusBadge.vue';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import MoneyText from '@/ui/MoneyText.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import type { CreditNote } from './types';

/** Credit notes, with the credit not yet applied to an invoice (FR-3.5). */
withDefaults(defineProps<{ creditNotes: CreditNote[]; loading?: boolean; showCustomer?: boolean }>(), { loading: false, showCustomer: true });
</script>

<template>
    <table class="w-full border-collapse bg-white" :aria-busy="loading">
        <caption class="sr-only">{{ t('sales.credit_notes.title') }}</caption>
        <thead class="border-b border-slate-300 text-left text-slate-600">
            <tr>
                <th scope="col" class="w-32 px-2 py-1.5 font-medium">{{ t('sales.credit_notes.number') }}</th>
                <th v-if="showCustomer" scope="col" class="px-2 py-1.5 font-medium">{{ t('sales.customer') }}</th>
                <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('sales.invoices.issue_date') }}</th>
                <th scope="col" class="w-32 px-2 py-1.5 font-medium">{{ t('sales.credit_notes.invoice') }}</th>
                <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('documents.filters.status') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('documents.totals.total') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('sales.credit_notes.unapplied') }}</th>
            </tr>
        </thead>
        <tbody>
            <SkeletonRows v-if="loading && creditNotes.length === 0" :columns="showCustomer ? 7 : 6" />
            <tr v-for="note in creditNotes" :key="note.id" class="border-b border-slate-100 hover:bg-slate-50">
                <td class="px-2 py-1 font-mono">
                    <RouterLink :to="{ name: 'credit-note', params: { id: note.id } }" class="text-blue-800 hover:underline">{{ note.number ?? t('documents.draft') }}</RouterLink>
                </td>
                <td v-if="showCustomer" class="px-2 py-1">
                    <RouterLink v-if="note.customer" :to="{ name: 'customer', params: { id: note.customer.id } }" class="hover:underline">{{ note.customer.name }}</RouterLink>
                </td>
                <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(note.issue_date) }}</td>
                <td class="px-2 py-1 font-mono">
                    <RouterLink v-if="note.invoice" :to="{ name: 'invoice', params: { id: note.invoice.id } }" class="hover:underline">{{ note.invoice.number }}</RouterLink>
                </td>
                <td class="px-2 py-1"><StatusBadge :status="note.status" /></td>
                <td class="px-2 py-1 text-right"><MoneyText :value="note.total" /></td>
                <td class="px-2 py-1 text-right"><MoneyText :value="note.unallocated" blank-zero /></td>
            </tr>
            <tr v-if="!loading && creditNotes.length === 0">
                <td :colspan="showCustomer ? 7 : 6" class="px-2 py-4 text-center text-slate-500">{{ t('sales.credit_notes.empty') }}</td>
            </tr>
        </tbody>
    </table>
</template>
