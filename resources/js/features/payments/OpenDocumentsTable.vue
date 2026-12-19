<script setup lang="ts">
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { formatMoney, toInput } from '@/lib/money';
import type { AllocationRow, OpenDocument } from './allocation';

/**
 * A party's open documents with an "apply" amount per row (FR-5.1). Typing
 * "=" or double-clicking the open amount fills the row with what is open.
 */
const props = defineProps<{
    documents: OpenDocument[];
    rows: AllocationRow[];
    currency: string;
    invalidRows: Set<number>;
    kind: 'invoice' | 'bill';
    disabled?: boolean;
}>();

const emit = defineEmits<{ 'update:rows': [rows: AllocationRow[]] }>();

function amountFor(id: number): string {
    return props.rows.find((row) => row.documentId === id)?.amount ?? '';
}

function set(id: number, amount: string): void {
    const document = props.documents.find((candidate) => candidate.id === id);
    const value = amount.trim() === '=' && document !== undefined ? toInput(document.open, props.currency) : amount;
    const others = props.rows.filter((row) => row.documentId !== id);
    emit('update:rows', [...others, { documentId: id, amount: value }]);
}
</script>

<template>
    <div class="max-h-72 overflow-auto rounded border border-slate-300">
        <table class="w-full border-collapse bg-white">
            <caption class="sr-only">{{ t(`payments.open_documents.caption_${kind}`) }}</caption>
            <thead class="sticky top-0 border-b border-slate-300 bg-slate-50 text-left text-slate-600">
                <tr>
                    <th scope="col" class="px-2 py-1 font-medium">{{ t('payments.open_documents.number') }}</th>
                    <th scope="col" class="w-28 px-2 py-1 font-medium">{{ t('payments.open_documents.date') }}</th>
                    <th scope="col" class="w-28 px-2 py-1 font-medium">{{ t('payments.open_documents.due') }}</th>
                    <th scope="col" class="w-32 px-2 py-1 text-right font-medium">{{ t('payments.open_documents.total') }}</th>
                    <th scope="col" class="w-32 px-2 py-1 text-right font-medium">{{ t('payments.open_documents.open') }}</th>
                    <th scope="col" class="w-36 px-2 py-1 text-right font-medium">{{ t('payments.open_documents.apply') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="document in documents" :key="document.id" class="border-b border-slate-100">
                    <td class="px-2 py-0.5 font-mono">{{ document.number }}</td>
                    <td class="px-2 py-0.5 whitespace-nowrap">{{ formatDate(document.date) }}</td>
                    <td class="px-2 py-0.5 whitespace-nowrap">{{ document.due === null ? '—' : formatDate(document.due) }}</td>
                    <td class="px-2 py-0.5 text-right tabular">{{ formatMoney(document.total, currency) }}</td>
                    <td
                        class="cursor-pointer px-2 py-0.5 text-right tabular hover:underline"
                        :title="t('payments.open_documents.fill_hint')"
                        @dblclick="!disabled && set(document.id, '=')"
                    >
                        {{ formatMoney(document.open, currency) }}
                    </td>
                    <td class="px-1 py-0.5">
                        <input
                            :value="amountFor(document.id)"
                            inputmode="decimal"
                            class="w-full rounded border px-1.5 py-0.5 text-right tabular"
                            :class="invalidRows.has(document.id) ? 'border-red-500 bg-red-50' : 'border-slate-300'"
                            :aria-label="t('payments.open_documents.apply_label', { number: document.number ?? '' })"
                            :aria-invalid="invalidRows.has(document.id) || undefined"
                            :disabled="disabled"
                            @input="set(document.id, ($event.target as HTMLInputElement).value)"
                        >
                    </td>
                </tr>
                <tr v-if="documents.length === 0">
                    <td colspan="6" class="px-2 py-3 text-center text-slate-500">{{ t(`payments.open_documents.none_${kind}`) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
