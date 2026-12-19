<script setup lang="ts">
import { t } from '@/i18n';
import { formatMoney } from '@/lib/money';
import { trimQuantity } from './lines';
import type { PreviewModel } from './types';

/**
 * A document as its PDF lays it out (SRS §8 invoice editor). Mirrors
 * resources/views/pdf/invoice.blade.php: the same blocks in the same order,
 * Y-m-d dates and locale currency formatting like MoneyFormatter. A change
 * to one should be made to the other.
 */
const props = defineProps<{ model: PreviewModel }>();

const money = (amount: bigint): string => formatMoney(amount, props.model.currency);
const rate = (value: string): string => `${trimQuantity(value)}%`;
</script>

<template>
    <article
        class="relative overflow-hidden rounded border border-slate-300 bg-white p-8 text-[13px] leading-snug text-gray-800 shadow-sm"
        :aria-label="t('documents.preview.label')"
    >
        <div
            v-if="model.stamp !== null"
            class="pointer-events-none absolute top-1/3 left-1/5 -rotate-30 text-7xl font-bold text-red-600 opacity-15 select-none"
            aria-hidden="true"
        >
            {{ t(`documents.preview.stamp_${model.stamp}`) }}
        </div>

        <div class="flex justify-between gap-6">
            <div>
                <h2 class="text-2xl font-semibold">{{ model.title }}</h2>
                <div class="font-semibold">{{ model.tenantName }}</div>
            </div>
            <div class="text-right">
                <div><span class="text-gray-500">{{ model.numberLabel }}</span> {{ model.number ?? '—' }}</div>
                <div v-for="date in model.dates" :key="date.label"><span class="text-gray-500">{{ date.label }}</span> {{ date.value || '—' }}</div>
                <div v-if="model.reference"><span class="text-gray-500">{{ t('documents.preview.reference') }}</span> {{ model.reference }}</div>
            </div>
        </div>

        <div class="mt-5">
            <div class="text-gray-500">{{ model.partyLabel }}</div>
            <template v-if="model.party !== null">
                <div class="font-semibold">{{ model.party.name }}</div>
                <div v-for="(line, index) in model.party.lines" :key="index">{{ line }}</div>
                <div v-if="model.party.email">{{ model.party.email }}</div>
            </template>
            <div v-else class="text-gray-400">—</div>
        </div>

        <table class="mt-6 w-full border-collapse">
            <thead>
                <tr class="border-b border-gray-400 text-left text-xs">
                    <th class="p-1.5 font-semibold">{{ t('documents.lines.description') }}</th>
                    <th class="p-1.5 text-right font-semibold">{{ t('documents.preview.qty') }}</th>
                    <th class="p-1.5 text-right font-semibold">{{ t('documents.lines.unit_price') }}</th>
                    <th class="p-1.5 text-right font-semibold">{{ t('documents.lines.tax') }}</th>
                    <th class="p-1.5 text-right font-semibold">{{ t('documents.lines.amount') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(line, index) in model.lines" :key="index" class="border-b border-gray-200 align-top">
                    <td class="p-1.5 whitespace-pre-line">{{ line.description || '—' }}</td>
                    <td class="p-1.5 text-right tabular">{{ trimQuantity(line.quantity) }}</td>
                    <td class="p-1.5 text-right tabular">{{ money(line.unitPrice) }}</td>
                    <td class="p-1.5 text-right tabular">{{ line.taxRate !== null ? rate(line.taxRate) : '—' }}</td>
                    <td class="p-1.5 text-right tabular">{{ money(line.lineTotal) }}</td>
                </tr>
            </tbody>
        </table>

        <table class="mt-3 ml-auto w-[45%] border-collapse tabular">
            <tbody>
                <tr>
                    <td class="px-1.5 py-1">{{ t('documents.totals.subtotal') }}</td>
                    <td class="px-1.5 py-1 text-right">{{ money(model.subtotal) }}</td>
                </tr>
                <tr v-if="model.discount > 0n">
                    <td class="px-1.5 py-1">{{ t('documents.totals.discount') }}</td>
                    <td class="px-1.5 py-1 text-right">−{{ money(model.discount) }}</td>
                </tr>
                <tr>
                    <td class="px-1.5 py-1">{{ t('documents.totals.tax') }}</td>
                    <td class="px-1.5 py-1 text-right">{{ money(model.tax) }}</td>
                </tr>
                <tr class="border-t border-gray-800 text-[14px] font-bold">
                    <td class="px-1.5 py-1">{{ t('documents.totals.total') }}</td>
                    <td class="px-1.5 py-1 text-right">{{ money(model.total) }}</td>
                </tr>
            </tbody>
        </table>

        <p v-if="model.fxNote" class="mt-3 text-gray-500">{{ model.fxNote }}</p>

        <div v-if="model.notes" class="mt-6">
            <div class="text-gray-500">{{ t('documents.preview.notes') }}</div>
            <div class="whitespace-pre-line">{{ model.notes }}</div>
        </div>
    </article>
</template>
