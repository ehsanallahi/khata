<script setup lang="ts">
import { t } from '@/i18n';
import MoneyText from '@/ui/MoneyText.vue';
import { trimQuantity } from './lines';
import type { DocumentCore } from './types';

/** A posted document's lines and totals, read-only, with each line's account. */
defineProps<{ document: DocumentCore; accountLabel: string }>();
</script>

<template>
    <table class="w-full border-collapse bg-white">
        <caption class="sr-only">{{ t('documents.lines.caption') }}</caption>
        <thead class="border-b border-slate-300 text-left text-slate-600">
            <tr>
                <th scope="col" class="px-2 py-1.5 font-medium">{{ t('documents.lines.description') }}</th>
                <th scope="col" class="px-2 py-1.5 font-medium">{{ accountLabel }}</th>
                <th scope="col" class="w-20 px-2 py-1.5 text-right font-medium">{{ t('documents.lines.quantity') }}</th>
                <th scope="col" class="w-32 px-2 py-1.5 text-right font-medium">{{ t('documents.lines.unit_price') }}</th>
                <th scope="col" class="w-32 px-2 py-1.5 font-medium">{{ t('documents.lines.tax') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('documents.lines.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="line in document.lines ?? []" :key="line.line_number" class="border-b border-slate-100 align-top">
                <td class="px-2 py-1 whitespace-pre-line">{{ line.description }}</td>
                <td class="px-2 py-1">
                    <RouterLink :to="{ name: 'account-ledger', params: { id: line.account.id } }" class="hover:underline">
                        <span class="font-mono">{{ line.account.code }}</span> · {{ line.account.name }}
                    </RouterLink>
                </td>
                <td class="px-2 py-1 text-right tabular">{{ trimQuantity(line.quantity) }}</td>
                <td class="px-2 py-1 text-right"><MoneyText :value="line.unit_price" /></td>
                <td class="px-2 py-1">{{ line.tax_rate === null ? '—' : `${line.tax_rate.name ?? ''} ${trimQuantity(line.tax_rate.rate)}%` }}</td>
                <td class="px-2 py-1 text-right"><MoneyText :value="line.line_total" /></td>
            </tr>
        </tbody>
        <tfoot class="tabular">
            <tr>
                <td colspan="5" class="px-2 pt-2 text-right text-slate-600">{{ t('documents.totals.subtotal') }}</td>
                <td class="px-2 pt-2 text-right"><MoneyText :value="document.subtotal" /></td>
            </tr>
            <tr v-if="document.discount.amount > 0">
                <td colspan="5" class="px-2 text-right text-slate-600">{{ t('documents.totals.discount') }}</td>
                <td class="px-2 text-right">−<MoneyText :value="document.discount" /></td>
            </tr>
            <tr>
                <td colspan="5" class="px-2 text-right text-slate-600">{{ t('documents.totals.tax') }}</td>
                <td class="px-2 text-right"><MoneyText :value="document.tax" /></td>
            </tr>
            <tr class="font-semibold">
                <td colspan="5" class="px-2 pb-2 text-right">{{ t('documents.totals.total') }}</td>
                <td class="border-t border-slate-800 px-2 pb-2 text-right"><MoneyText :value="document.total" /></td>
            </tr>
        </tfoot>
    </table>
</template>
