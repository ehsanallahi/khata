<script setup lang="ts">
import StatusBadge from '@/features/documents/StatusBadge.vue';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import MoneyText from '@/ui/MoneyText.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import type { Invoice } from './types';

/** Invoices with their derived status and what is still open (FR-3.6). */
withDefaults(defineProps<{ invoices: Invoice[]; loading?: boolean; showCustomer?: boolean }>(), { loading: false, showCustomer: true });
</script>

<template>
    <table class="w-full border-collapse bg-white" :aria-busy="loading">
        <caption class="sr-only">{{ t('sales.invoices.title') }}</caption>
        <thead class="border-b border-slate-300 text-left text-slate-600">
            <tr>
                <th scope="col" class="w-32 px-2 py-1.5 font-medium">{{ t('sales.invoices.number') }}</th>
                <th v-if="showCustomer" scope="col" class="px-2 py-1.5 font-medium">{{ t('sales.customer') }}</th>
                <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('sales.invoices.issue_date') }}</th>
                <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('sales.invoices.due_date') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 font-medium">{{ t('documents.filters.status') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('documents.totals.total') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('sales.invoices.open') }}</th>
            </tr>
        </thead>
        <tbody>
            <SkeletonRows v-if="loading && invoices.length === 0" :columns="showCustomer ? 7 : 6" />
            <tr v-for="invoice in invoices" :key="invoice.id" class="border-b border-slate-100 hover:bg-slate-50">
                <td class="px-2 py-1 font-mono">
                    <RouterLink :to="{ name: 'invoice', params: { id: invoice.id } }" class="text-blue-800 hover:underline">
                        {{ invoice.number ?? t('documents.draft') }}
                    </RouterLink>
                </td>
                <td v-if="showCustomer" class="px-2 py-1">
                    <RouterLink v-if="invoice.customer" :to="{ name: 'customer', params: { id: invoice.customer.id } }" class="hover:underline">{{ invoice.customer.name }}</RouterLink>
                </td>
                <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(invoice.issue_date) }}</td>
                <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(invoice.due_date) }}</td>
                <td class="px-2 py-1"><StatusBadge :status="invoice.display_status" :overdue="invoice.is_overdue" /></td>
                <td class="px-2 py-1 text-right"><MoneyText :value="invoice.total" /></td>
                <td class="px-2 py-1 text-right"><MoneyText :value="invoice.open" blank-zero /></td>
            </tr>
            <tr v-if="!loading && invoices.length === 0">
                <td :colspan="showCustomer ? 7 : 6" class="px-2 py-4 text-center text-slate-500">{{ t('sales.invoices.empty') }}</td>
            </tr>
        </tbody>
    </table>
</template>
