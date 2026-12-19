<script setup lang="ts">
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import MoneyText from '@/ui/MoneyText.vue';
import type { Allocation } from './types';

/**
 * What settled a document, or what a payment or credit settled (FR-5.1).
 * `side` picks which end of each allocation to show: the payments and
 * credits on an invoice, or the documents on a payment. Reversed
 * allocations stay listed, struck through: nothing is deleted.
 */
defineProps<{ allocations: Allocation[]; side: 'source' | 'target' }>();

function link(allocation: Allocation, side: 'source' | 'target') {
    if (side === 'source') {
        return allocation.payment !== null
            ? { kind: t('documents.allocations.payment'), number: allocation.payment.number, to: { name: 'payment', params: { id: allocation.payment.id } } }
            : { kind: t('documents.allocations.credit_note'), number: allocation.credit_note?.number ?? null, to: { name: 'credit-note', params: { id: allocation.credit_note?.id ?? 0 } } };
    }

    return allocation.invoice !== null
        ? { kind: t('documents.allocations.invoice'), number: allocation.invoice.number, to: { name: 'invoice', params: { id: allocation.invoice.id } } }
        : { kind: t('documents.allocations.bill'), number: allocation.bill?.number ?? null, to: { name: 'bill', params: { id: allocation.bill?.id ?? 0 } } };
}
</script>

<template>
    <table class="w-full border-collapse bg-white">
        <caption class="sr-only">{{ t('documents.allocations.title') }}</caption>
        <thead class="border-b border-slate-300 text-left text-slate-600">
            <tr>
                <th scope="col" class="w-28 px-2 py-1 font-medium">{{ t('documents.allocations.date') }}</th>
                <th scope="col" class="px-2 py-1 font-medium">{{ t('documents.allocations.applied') }}</th>
                <th scope="col" class="w-36 px-2 py-1 text-right font-medium">{{ t('documents.allocations.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="allocation in allocations" :key="allocation.id" class="border-b border-slate-100" :class="allocation.reversed_at !== null ? 'text-slate-400' : ''">
                <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(allocation.allocation_date) }}</td>
                <td class="px-2 py-1">
                    <span class="text-slate-500">{{ link(allocation, side).kind }}</span>
                    <RouterLink :to="link(allocation, side).to" class="ml-1 font-mono text-blue-800 hover:underline" :class="allocation.reversed_at !== null ? 'line-through' : ''">
                        {{ link(allocation, side).number }}
                    </RouterLink>
                    <span v-if="allocation.reversed_at !== null" class="ml-1 text-xs">{{ t('documents.allocations.reversed') }}</span>
                    <RouterLink
                        v-if="allocation.fx_entry_id !== null"
                        :to="{ name: 'journal-entry', params: { id: allocation.fx_entry_id } }"
                        class="ml-2 text-xs text-blue-800 hover:underline"
                    >
                        {{ t('documents.allocations.fx_entry') }}
                    </RouterLink>
                </td>
                <td class="px-2 py-1 text-right" :class="allocation.reversed_at !== null ? 'line-through' : ''"><MoneyText :value="allocation.amount" /></td>
            </tr>
            <tr v-if="allocations.length === 0">
                <td colspan="3" class="px-2 py-3 text-center text-slate-500">{{ t('documents.allocations.empty') }}</td>
            </tr>
        </tbody>
    </table>
</template>
