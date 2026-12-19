<script setup lang="ts">
import { computed, nextTick } from 'vue';
import { t } from '@/i18n';
import { formatMoney, parseAmount, toInput } from '@/lib/money';
import Combobox from '@/ui/Combobox.vue';
import type { ComboboxOption } from '@/ui/combobox';
import { emptyLine, isBlank, lineIssues, totals, withAmount, type GridLine, type LineIssue } from './grid';

/**
 * The journal entry grid (SRS §8), driven entirely from the keyboard:
 *
 *   Tab / Shift+Tab   move across cells (account → memo → debit → credit)
 *   Enter             insert a row below and go to its account cell
 *   Ctrl+Delete       remove the current row
 *   ↑ ↓ in a list     choose an account; Enter or Tab takes it
 *
 * Debit and credit are mutually exclusive per line. Focusing an empty amount
 * cell while the entry is out of balance fills in the amount that balances
 * it, selected so typing replaces it. The footer shows both totals and the
 * difference, red until it reaches zero.
 */
const props = withDefaults(
    defineProps<{
        modelValue: GridLine[];
        currency: string;
        accounts: ComboboxOption[];
        /** Show incomplete-line markers (after a save attempt). */
        showIssues?: boolean;
        disabled?: boolean;
    }>(),
    { showIssues: false, disabled: false },
);

const emit = defineEmits<{ 'update:modelValue': [lines: GridLine[]] }>();

const accountCells = new Map<number, { focus: () => void }>();

function setAccountCell(key: number, component: unknown): void {
    if (component !== null && typeof component === 'object' && 'focus' in component) {
        accountCells.set(key, component as { focus: () => void });
    } else {
        accountCells.delete(key);
    }
}

const sums = computed(() => totals(props.modelValue, props.currency));
const balanced = computed(() => sums.value.difference === 0n);

function update(index: number, line: GridLine): void {
    const lines = [...props.modelValue];
    lines[index] = line;
    emit('update:modelValue', lines);
}

function setAccount(index: number, accountId: number | null): void {
    const line = props.modelValue[index];
    if (line !== undefined) {
        update(index, { ...line, accountId });
    }
}

function setMemo(index: number, memo: string): void {
    const line = props.modelValue[index];
    if (line !== undefined) {
        update(index, { ...line, memo });
    }
}

function setAmount(index: number, side: 'debit' | 'credit', value: string): void {
    const line = props.modelValue[index];
    if (line !== undefined) {
        update(index, withAmount(line, side, value));
    }
}

/** Offer the balancing amount in an empty cell on the side that needs it. */
function suggest(index: number, side: 'debit' | 'credit', event: FocusEvent): void {
    const line = props.modelValue[index];
    const difference = sums.value.difference;
    if (line === undefined || line.debit.trim() !== '' || line.credit.trim() !== '' || difference === 0n) {
        return;
    }

    const needed = side === 'credit' ? difference : -difference;
    if (needed > 0n) {
        update(index, withAmount(line, side, toInput(needed, props.currency)));
        void nextTick(() => (event.target as HTMLInputElement | null)?.select());
    }
}

/** Tidy a typed amount on the way out: "1,234.5" becomes "1234.50". */
function normalise(index: number, side: 'debit' | 'credit'): void {
    const line = props.modelValue[index];
    if (line === undefined) {
        return;
    }
    const parsed = parseAmount(line[side], props.currency);
    if (parsed.kind === 'amount') {
        update(index, { ...line, [side]: parsed.minor === 0n ? '' : toInput(parsed.minor, props.currency) });
    }
}

async function focusAccount(key: number): Promise<void> {
    await nextTick();
    accountCells.get(key)?.focus();
}

function insertBelow(index: number): void {
    const line = emptyLine();
    const lines = [...props.modelValue];
    lines.splice(index + 1, 0, line);
    emit('update:modelValue', lines);
    void focusAccount(line.key);
}

function remove(index: number): void {
    const lines = props.modelValue.filter((_, i) => i !== index);
    // Keep two rows on screen; an entry needs at least two lines.
    while (lines.length < 2) {
        lines.push(emptyLine());
    }
    emit('update:modelValue', lines);

    const next = lines[Math.min(index, lines.length - 1)];
    if (next !== undefined) {
        void focusAccount(next.key);
    }
}

function onRowKeydown(index: number, event: KeyboardEvent): void {
    if (props.disabled) {
        return;
    }
    if (event.key === 'Enter' && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
        event.preventDefault();
        insertBelow(index);
    } else if ((event.key === 'Delete' || event.key === 'Backspace') && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        remove(index);
    }
}

function issuesOf(line: GridLine): Set<LineIssue> {
    const all = lineIssues(line, props.currency);
    // Malformed amounts show at once; missing pieces wait for a save attempt.
    return new Set(props.showIssues ? all : all.filter((issue) => issue === 'invalid_debit' || issue === 'invalid_credit'));
}

const rows = computed(() => props.modelValue.map((line) => ({ line, issues: issuesOf(line), blank: isBlank(line) })));
</script>

<template>
    <div class="overflow-visible rounded border border-slate-300 bg-white">
        <table class="w-full border-collapse">
            <caption class="sr-only">{{ t('journal.grid.caption') }}</caption>
            <thead class="border-b border-slate-300 bg-slate-50 text-left text-slate-600">
                <tr>
                    <th scope="col" class="w-10 px-2 py-1 text-right font-medium">#</th>
                    <th scope="col" class="w-[34%] px-2 py-1 font-medium">{{ t('journal.account') }}</th>
                    <th scope="col" class="px-2 py-1 font-medium">{{ t('journal.memo') }}</th>
                    <th scope="col" class="w-40 px-2 py-1 text-right font-medium">{{ t('journal.debit') }}</th>
                    <th scope="col" class="w-40 px-2 py-1 text-right font-medium">{{ t('journal.credit') }}</th>
                    <th scope="col" class="w-8"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="({ line, issues, blank }, index) in rows"
                    :key="line.key"
                    class="border-b border-slate-200 focus-within:bg-blue-50/40"
                    @keydown="onRowKeydown(index, $event)"
                >
                    <td class="px-2 text-right text-slate-400 tabular">{{ index + 1 }}</td>
                    <td class="border-l border-slate-200 p-0" :class="issues.has('account') ? 'bg-red-50' : ''">
                        <Combobox
                            :ref="(component) => setAccountCell(line.key, component)"
                            :model-value="line.accountId"
                            :input-id="`line-${line.key}-account`"
                            :label="t('journal.grid.account_label', { line: index + 1 })"
                            :placeholder="blank ? t('journal.grid.account_placeholder') : ''"
                            :options="accounts"
                            :invalid="issues.has('account')"
                            :disabled="disabled"
                            @update:model-value="setAccount(index, $event)"
                        />
                    </td>
                    <td class="border-l border-slate-200 p-0">
                        <input
                            :value="line.memo"
                            :aria-label="t('journal.grid.memo_label', { line: index + 1 })"
                            maxlength="1000"
                            class="w-full border-0 bg-transparent px-1.5 py-1 outline-offset-[-2px]"
                            :disabled="disabled"
                            @input="setMemo(index, ($event.target as HTMLInputElement).value)"
                        >
                    </td>
                    <td
                        v-for="side in (['debit', 'credit'] as const)"
                        :key="side"
                        class="border-l border-slate-200 p-0"
                        :class="issues.has(`invalid_${side}`) || issues.has('both_sides') || issues.has('amount') ? 'bg-red-50' : ''"
                    >
                        <input
                            :value="line[side]"
                            inputmode="decimal"
                            autocomplete="off"
                            :aria-label="t(`journal.grid.${side}_label`, { line: index + 1 })"
                            :aria-invalid="issues.has(`invalid_${side}`) || undefined"
                            class="tabular w-full border-0 bg-transparent px-1.5 py-1 text-right outline-offset-[-2px]"
                            :disabled="disabled"
                            @focus="suggest(index, side, $event)"
                            @input="setAmount(index, side, ($event.target as HTMLInputElement).value)"
                            @blur="normalise(index, side)"
                        >
                    </td>
                    <td class="border-l border-slate-200 text-center">
                        <button
                            type="button"
                            tabindex="-1"
                            class="px-1 text-slate-400 hover:text-red-700 disabled:opacity-30"
                            :aria-label="t('journal.grid.remove_line', { line: index + 1 })"
                            :disabled="disabled"
                            @click="remove(index)"
                        >
                            ×
                        </button>
                    </td>
                </tr>
            </tbody>
            <tfoot class="bg-slate-50 font-medium">
                <tr>
                    <td colspan="3" class="px-2 py-1.5">
                        <button
                            type="button"
                            class="font-normal text-blue-800 hover:underline disabled:opacity-40"
                            :disabled="disabled"
                            @click="insertBelow(modelValue.length - 1)"
                        >
                            {{ t('journal.grid.add_line') }}
                        </button>
                        <span class="ml-3 font-normal text-slate-500">{{ t('journal.grid.keys') }}</span>
                    </td>
                    <td class="tabular px-2 py-1.5 text-right">{{ formatMoney(sums.debit, currency) }}</td>
                    <td class="tabular px-2 py-1.5 text-right">{{ formatMoney(sums.credit, currency) }}</td>
                    <td />
                </tr>
                <tr>
                    <td colspan="3" class="px-2 pb-1.5 text-right font-normal text-slate-600">{{ t('journal.grid.difference') }}</td>
                    <td colspan="2" class="px-2 pb-1.5 text-right">
                        <output
                            aria-live="polite"
                            class="tabular"
                            :class="balanced ? 'text-green-800' : 'text-red-700'"
                        >
                            {{ balanced ? t('journal.grid.balanced') : formatMoney(sums.difference < 0n ? -sums.difference : sums.difference, currency) }}
                        </output>
                    </td>
                    <td />
                </tr>
            </tfoot>
        </table>
    </div>
</template>
