<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { t } from '@/i18n';
import { formatMoney } from '@/lib/money';
import Combobox from '@/ui/Combobox.vue';
import type { ComboboxOption } from '@/ui/combobox';
import { blankLine, lineIssues, type EditorLine } from './lines';
import type { TaxOption } from './types';

/**
 * Line items for invoices, credit notes, bills and expenses (SRS §8 invoice
 * editor): inline tax selection, an account per line, and the live line
 * amount. Keyboard-first like the journal grid: Enter adds a line below and
 * moves to it, Ctrl+Delete removes the current line. A new line takes the
 * account and tax rate of the line above, the common case on a document.
 */
const props = withDefaults(
    defineProps<{
        modelValue: EditorLine[];
        currency: string;
        accounts: ComboboxOption[];
        taxRates: TaxOption[];
        /** Line totals from the calculator, in line order. */
        amounts: bigint[];
        accountLabel: string;
        showIssues?: boolean;
        disabled?: boolean;
    }>(),
    { showIssues: false, disabled: false },
);

const emit = defineEmits<{ 'update:modelValue': [lines: EditorLine[]] }>();

const table = ref<HTMLTableElement | null>(null);

function update(index: number, changes: Partial<EditorLine>): void {
    emit(
        'update:modelValue',
        props.modelValue.map((line, i) => (i === index ? { ...line, ...changes } : line)),
    );
}

async function focusDescription(index: number): Promise<void> {
    await nextTick();
    table.value?.querySelectorAll<HTMLInputElement>('input[data-cell="description"]')[index]?.focus();
}

function addAfter(index: number): void {
    const above = props.modelValue[index];
    const lines = [...props.modelValue];
    lines.splice(index + 1, 0, blankLine({ accountId: above?.accountId ?? null, taxRateId: above?.taxRateId ?? null }));
    emit('update:modelValue', lines);
    void focusDescription(index + 1);
}

function remove(index: number): void {
    if (props.modelValue.length === 1) {
        // Keep one row to type into; clear it instead.
        emit('update:modelValue', [blankLine()]);
        void focusDescription(0);
        return;
    }
    emit(
        'update:modelValue',
        props.modelValue.filter((_, i) => i !== index),
    );
    void focusDescription(Math.max(0, index - 1));
}

function onKeydown(event: KeyboardEvent, index: number): void {
    // A button's own Enter (remove) is not "add a line".
    if (props.disabled || (event.target as HTMLElement).tagName === 'BUTTON') {
        return;
    }
    if (event.key === 'Enter' && !event.shiftKey && !event.ctrlKey && !event.metaKey) {
        event.preventDefault();
        addAfter(index);
    } else if (event.key === 'Delete' && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        remove(index);
    }
}

function issues(line: EditorLine) {
    return props.showIssues ? lineIssues(line, props.currency) : { description: false, account: false, quantity: false, unitPrice: false };
}

const cell = 'w-full rounded-none border-0 bg-transparent px-1.5 py-1 outline-offset-[-2px]';
</script>

<template>
    <div class="overflow-x-auto rounded border border-slate-300 bg-white">
        <table ref="table" class="w-full border-collapse">
            <caption class="sr-only">{{ t('documents.lines.caption') }}</caption>
            <thead class="border-b border-slate-300 bg-slate-50 text-left text-slate-600">
                <tr>
                    <th scope="col" class="w-8 px-1.5 py-1 text-right font-medium">#</th>
                    <th scope="col" class="min-w-56 px-1.5 py-1 font-medium">{{ t('documents.lines.description') }}</th>
                    <th scope="col" class="w-64 px-1.5 py-1 font-medium">{{ accountLabel }}</th>
                    <th scope="col" class="w-20 px-1.5 py-1 text-right font-medium">{{ t('documents.lines.quantity') }}</th>
                    <th scope="col" class="w-32 px-1.5 py-1 text-right font-medium">{{ t('documents.lines.unit_price') }}</th>
                    <th scope="col" class="w-40 px-1.5 py-1 font-medium">{{ t('documents.lines.tax') }}</th>
                    <th scope="col" class="w-36 px-1.5 py-1 text-right font-medium">{{ t('documents.lines.amount') }}</th>
                    <th scope="col" class="w-8"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(line, index) in modelValue"
                    :key="line.key"
                    class="border-b border-slate-200 focus-within:bg-blue-50/40"
                    @keydown="onKeydown($event, index)"
                >
                    <td class="px-1.5 text-right text-slate-400 tabular">{{ index + 1 }}</td>
                    <td class="border-l border-slate-200">
                        <input
                            :value="line.description"
                            data-cell="description"
                            maxlength="1000"
                            :class="[cell, issues(line).description ? 'bg-red-50' : '']"
                            :aria-label="t('documents.lines.description_label', { line: index + 1 })"
                            :aria-invalid="issues(line).description || undefined"
                            :disabled="disabled"
                            @input="update(index, { description: ($event.target as HTMLInputElement).value })"
                        >
                    </td>
                    <td class="border-l border-slate-200">
                        <Combobox
                            :model-value="line.accountId"
                            :options="accounts"
                            :label="t('documents.lines.account_label', { line: index + 1, account: accountLabel })"
                            :placeholder="t('documents.lines.account_placeholder')"
                            :invalid="issues(line).account"
                            :disabled="disabled"
                            @update:model-value="update(index, { accountId: $event })"
                        />
                    </td>
                    <td class="border-l border-slate-200">
                        <input
                            :value="line.quantity"
                            inputmode="decimal"
                            :class="[cell, 'tabular text-right', issues(line).quantity ? 'bg-red-50' : '']"
                            :aria-label="t('documents.lines.quantity_label', { line: index + 1 })"
                            :aria-invalid="issues(line).quantity || undefined"
                            :disabled="disabled"
                            @input="update(index, { quantity: ($event.target as HTMLInputElement).value })"
                        >
                    </td>
                    <td class="border-l border-slate-200">
                        <input
                            :value="line.unitPrice"
                            inputmode="decimal"
                            :placeholder="formatMoney(0, currency)"
                            :class="[cell, 'tabular text-right', issues(line).unitPrice ? 'bg-red-50' : '']"
                            :aria-label="t('documents.lines.unit_price_label', { line: index + 1 })"
                            :aria-invalid="issues(line).unitPrice || undefined"
                            :disabled="disabled"
                            @input="update(index, { unitPrice: ($event.target as HTMLInputElement).value })"
                        >
                    </td>
                    <td class="border-l border-slate-200">
                        <select
                            :value="line.taxRateId ?? ''"
                            :class="[cell, 'py-[5px]']"
                            :aria-label="t('documents.lines.tax_label', { line: index + 1 })"
                            :disabled="disabled"
                            @change="update(index, { taxRateId: ($event.target as HTMLSelectElement).value === '' ? null : Number(($event.target as HTMLSelectElement).value) })"
                        >
                            <option value="">{{ t('documents.lines.no_tax') }}</option>
                            <option v-for="rate in taxRates" :key="rate.id" :value="rate.id">{{ rate.name }} ({{ rate.rate }}%)</option>
                        </select>
                    </td>
                    <td class="border-l border-slate-200 px-1.5 text-right tabular" :aria-label="t('documents.lines.amount_label', { line: index + 1 })">
                        {{ formatMoney(amounts[index] ?? 0n, currency) }}
                    </td>
                    <td class="text-center">
                        <button
                            type="button"
                            class="rounded px-1.5 text-slate-400 hover:bg-red-50 hover:text-red-700"
                            :aria-label="t('documents.lines.remove', { line: index + 1 })"
                            :disabled="disabled"
                            @click="remove(index)"
                        >
                            ×
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
        <div class="flex items-center justify-between border-t border-slate-200 px-2 py-1">
            <button type="button" class="text-blue-800 hover:underline disabled:opacity-50" :disabled="disabled" @click="addAfter(modelValue.length - 1)">
                + {{ t('documents.lines.add') }}
            </button>
            <span class="text-xs text-slate-500">{{ t('documents.lines.keys') }}</span>
        </div>
    </div>
</template>
