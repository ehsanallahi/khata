<script setup lang="ts">
import StatusBadge from '@/features/documents/StatusBadge.vue';
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import MoneyText from '@/ui/MoneyText.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import type { Bill } from './types';

/** Bills with their derived status and what is still to pay (FR-4.1). */
withDefaults(defineProps<{ bills: Bill[]; loading?: boolean; showVendor?: boolean }>(), { loading: false, showVendor: true });
</script>

<template>
    <table class="w-full border-collapse bg-white" :aria-busy="loading">
        <caption class="sr-only">{{ t('purchases.bills.title') }}</caption>
        <thead class="border-b border-slate-300 text-left text-slate-600">
            <tr>
                <th scope="col" class="w-32 px-2 py-1.5 font-medium">{{ t('purchases.bills.number') }}</th>
                <th v-if="showVendor" scope="col" class="px-2 py-1.5 font-medium">{{ t('purchases.vendor') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 font-medium">{{ t('purchases.bills.vendor_reference') }}</th>
                <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('purchases.bills.bill_date') }}</th>
                <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('purchases.bills.due_date') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 font-medium">{{ t('documents.filters.status') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('documents.totals.total') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('purchases.bills.open') }}</th>
            </tr>
        </thead>
        <tbody>
            <SkeletonRows v-if="loading && bills.length === 0" :columns="showVendor ? 8 : 7" />
            <tr v-for="bill in bills" :key="bill.id" class="border-b border-slate-100 hover:bg-slate-50">
                <td class="px-2 py-1 font-mono">
                    <RouterLink :to="{ name: 'bill', params: { id: bill.id } }" class="text-blue-800 hover:underline">{{ bill.number ?? t('documents.draft') }}</RouterLink>
                </td>
                <td v-if="showVendor" class="px-2 py-1">
                    <RouterLink v-if="bill.vendor" :to="{ name: 'vendor', params: { id: bill.vendor.id } }" class="hover:underline">{{ bill.vendor.name }}</RouterLink>
                </td>
                <td class="px-2 py-1 text-slate-600">{{ bill.vendor_reference }}</td>
                <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(bill.bill_date) }}</td>
                <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(bill.due_date) }}</td>
                <td class="px-2 py-1"><StatusBadge :status="bill.display_status" :overdue="bill.is_overdue" /></td>
                <td class="px-2 py-1 text-right"><MoneyText :value="bill.total" /></td>
                <td class="px-2 py-1 text-right"><MoneyText :value="bill.open" blank-zero /></td>
            </tr>
            <tr v-if="!loading && bills.length === 0">
                <td :colspan="showVendor ? 8 : 7" class="px-2 py-4 text-center text-slate-500">{{ t('purchases.bills.empty') }}</td>
            </tr>
        </tbody>
    </table>
</template>
