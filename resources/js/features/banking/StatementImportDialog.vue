<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { errorMessage } from '@/lib/errors';
import { formatMoney } from '@/lib/money';
import MoneyText from '@/ui/MoneyText.vue';
import { bankingApi } from './api';
import type { BankStatement, ImportMapping, StatementPreview } from './types';

const props = defineProps<{
    open: boolean;
    bankAccountId: number;
    currency: string;
}>();

const emit = defineEmits<{
    close: [];
    imported: [statement: BankStatement];
}>();

const file = ref<File | null>(null);
const preview = ref<StatementPreview | null>(null);
const mapping = ref<ImportMapping | null>(null);
const loading = ref(false);
const importing = ref(false);
const error = ref<string | null>(null);
const idempotencyKey = ref(newIdempotencyKey());

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            file.value = null;
            preview.value = null;
            mapping.value = null;
            error.value = null;
            idempotencyKey.value = newIdempotencyKey();
        }
    },
);

const columnCount = computed(() => {
    const first = preview.value?.header.length ? preview.value.header : (preview.value?.raw[0] ?? []);

    return first.length;
});

const columnOptions = computed(() => {
    const header = preview.value?.header ?? [];

    return Array.from({ length: columnCount.value }, (_, index) => ({
        index,
        label: header[index] ? `${index + 1}: ${header[index]}` : `${t('banking.import.column')} ${index + 1}`,
    }));
});

const descriptionColumn = computed({
    get: () => mapping.value?.description_columns[0] ?? 0,
    set: (value: number) => {
        if (mapping.value !== null) {
            mapping.value = { ...mapping.value, description_columns: [value] };
        }
    },
});

async function onFileChange(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const selected = input.files?.[0] ?? null;
    file.value = selected;
    if (selected === null) {
        return;
    }

    await runPreview(undefined);
}

async function runPreview(customMapping?: ImportMapping): Promise<void> {
    if (file.value === null) {
        return;
    }

    loading.value = true;
    error.value = null;
    try {
        const result = await bankingApi.previewStatement(
            props.bankAccountId,
            file.value,
            customMapping as unknown as Record<string, unknown> | undefined,
        );
        preview.value = result;
        mapping.value = { ...result.mapping };
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}

async function submitImport(): Promise<void> {
    if (file.value === null || mapping.value === null) {
        return;
    }

    importing.value = true;
    error.value = null;
    try {
        const statement = await bankingApi.importStatement(
            props.bankAccountId,
            file.value,
            mapping.value as unknown as Record<string, unknown>,
            { idempotencyKey: idempotencyKey.value },
        );
        emit('imported', statement);
        emit('close');
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        importing.value = false;
    }
}
</script>

<template>
    <div v-if="open" class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/40 p-4">
        <div role="dialog" aria-modal="true" :aria-label="t('banking.import.title')" class="flex max-h-[90vh] w-full max-w-4xl flex-col rounded border border-slate-300 bg-white shadow-lg">
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                <h2 class="text-base font-semibold text-slate-900">{{ t('banking.import.title') }}</h2>
                <button type="button" class="rounded px-2 py-1 text-sm text-slate-600 hover:bg-slate-100" @click="emit('close')">
                    {{ t('common.cancel') }}
                </button>
            </div>

            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700" for="statement-csv-file">{{ t('banking.import.file_label') }}</label>
                    <input
                        id="statement-csv-file"
                        type="file"
                        accept=".csv,.txt,text/csv"
                        class="mt-1 block w-full text-sm text-slate-700 file:mr-3 file:rounded file:border file:border-slate-300 file:bg-slate-50 file:px-3 file:py-1.5 file:text-sm file:font-medium hover:file:bg-slate-100"
                        @change="onFileChange"
                    >
                </div>

                <p v-if="error !== null" role="alert" class="rounded border border-rose-300 bg-rose-50 px-3 py-2 text-sm text-rose-800">
                    {{ error }}
                </p>

                <p v-if="loading" class="text-sm text-slate-600">{{ t('banking.import.previewing') }}</p>

                <template v-if="preview !== null && mapping !== null">
                    <div class="rounded border border-slate-200 bg-slate-50 p-3">
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wide text-slate-600">
                                {{ t('banking.import.mapping_heading') }} ({{ preview.mapping_source }})
                            </span>
                            <button
                                type="button"
                                class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100"
                                :disabled="loading"
                                @click="runPreview(mapping)"
                            >
                                {{ t('banking.import.refresh_preview') }}
                            </button>
                        </div>

                        <div class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                            <label class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.delimiter') }}</span>
                                <select v-model="mapping.delimiter" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option value=",">, (comma)</option>
                                    <option value=";">; (semicolon)</option>
                                    <option value="&#9;">Tab</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.header_rows') }}</span>
                                <input v-model.number="mapping.header_rows" type="number" min="0" max="10" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                            </label>
                            <label class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.date_column') }}</span>
                                <select v-model.number="mapping.date_column" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option v-for="col in columnOptions" :key="col.index" :value="col.index">{{ col.label }}</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.date_format') }}</span>
                                <input v-model="mapping.date_format" type="text" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                            </label>
                            <label class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.description_column') }}</span>
                                <select v-model.number="descriptionColumn" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option v-for="col in columnOptions" :key="col.index" :value="col.index">{{ col.label }}</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.reference_column') }}</span>
                                <select v-model="mapping.reference_column" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option :value="null">—</option>
                                    <option v-for="col in columnOptions" :key="col.index" :value="col.index">{{ col.label }}</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.amount_mode') }}</span>
                                <select v-model="mapping.amount_mode" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option value="signed">{{ t('banking.import.mode_signed') }}</option>
                                    <option value="split">{{ t('banking.import.mode_split') }}</option>
                                </select>
                            </label>
                            <label v-if="mapping.amount_mode === 'signed'" class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.amount_column') }}</span>
                                <select v-model="mapping.amount_column" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option v-for="col in columnOptions" :key="col.index" :value="col.index">{{ col.label }}</option>
                                </select>
                            </label>
                            <template v-else>
                                <label class="block">
                                    <span class="text-xs text-slate-600">{{ t('banking.import.in_column') }}</span>
                                    <select v-model="mapping.in_column" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                        <option v-for="col in columnOptions" :key="col.index" :value="col.index">{{ col.label }}</option>
                                    </select>
                                </label>
                                <label class="block">
                                    <span class="text-xs text-slate-600">{{ t('banking.import.out_column') }}</span>
                                    <select v-model="mapping.out_column" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                        <option v-for="col in columnOptions" :key="col.index" :value="col.index">{{ col.label }}</option>
                                    </select>
                                </label>
                            </template>
                            <label class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.balance_column') }}</span>
                                <select v-model="mapping.balance_column" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option :value="null">—</option>
                                    <option v-for="col in columnOptions" :key="col.index" :value="col.index">{{ col.label }}</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs text-slate-600">{{ t('banking.import.decimal_separator') }}</span>
                                <select v-model="mapping.decimal_separator" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option value=".">.</option>
                                    <option value=",">,</option>
                                </select>
                            </label>
                            <label class="flex items-center gap-2 pt-4">
                                <input v-model="mapping.negate" type="checkbox" class="rounded border-slate-300">
                                <span class="text-xs text-slate-700">{{ t('banking.import.negate') }}</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-4 text-sm text-slate-700">
                        <span>{{ t('banking.import.summary_total', { count: String(preview.total) }) }}</span>
                        <span>{{ t('banking.import.summary_duplicates', { count: String(preview.duplicates) }) }}</span>
                        <span v-if="preview.errors.length > 0" class="font-medium text-rose-700">
                            {{ t('banking.import.summary_errors', { count: String(preview.errors.length) }) }}
                        </span>
                    </div>

                    <div v-if="preview.errors.length > 0" class="max-h-28 overflow-y-auto rounded border border-rose-200 bg-rose-50 p-2 text-xs text-rose-800">
                        <div v-for="err in preview.errors" :key="err.row">
                            Row {{ err.row }}: {{ err.message }}
                        </div>
                    </div>

                    <div v-if="preview.rows.length > 0" class="overflow-x-auto rounded border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                            <thead class="bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="px-2 py-1.5">{{ t('common.date') }}</th>
                                    <th class="px-2 py-1.5">{{ t('common.description') }}</th>
                                    <th class="px-2 py-1.5">{{ t('common.reference') }}</th>
                                    <th class="px-2 py-1.5 text-right">{{ t('common.amount') }}</th>
                                    <th class="px-2 py-1.5 text-right">{{ t('banking.import.balance') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="row in preview.rows" :key="row.row">
                                    <td class="whitespace-nowrap px-2 py-1">{{ row.date }}</td>
                                    <td class="px-2 py-1">{{ row.description }}</td>
                                    <td class="px-2 py-1 text-slate-500">{{ row.reference ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-2 py-1 text-right font-mono">
                                        <MoneyText :value="{ amount: row.amount, currency, formatted: formatMoney(row.amount, currency) }" />
                                    </td>
                                    <td class="whitespace-nowrap px-2 py-1 text-right font-mono text-slate-600">
                                        {{ row.balance === null ? '—' : formatMoney(row.balance, currency) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-200 px-4 py-3">
                <button type="button" class="rounded border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50" @click="emit('close')">
                    {{ t('common.cancel') }}
                </button>
                <button
                    type="button"
                    class="rounded bg-blue-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-800 disabled:opacity-50"
                    :disabled="importing || preview === null || preview.total === 0 || preview.errors.length > 0"
                    @click="submitImport"
                >
                    {{ importing ? t('banking.import.importing') : t('banking.import.submit') }}
                </button>
            </div>
        </div>
    </div>
</template>
