<script setup lang="ts">
import { t } from '@/i18n';
import Combobox from '@/ui/Combobox.vue';
import type { ComboboxOption } from '@/ui/combobox';
import type { DocumentFilters } from './types';

/**
 * Filters over a document list: status (stored or derived), party, date
 * range and free text. The store owns the values: this emits changes, and
 * the parent merges them into the store's filters.
 */
defineProps<{
    filters: DocumentFilters;
    statuses: { value: string; label: string }[];
    partyLabel: string;
    parties: ComboboxOption[];
    idPrefix: string;
}>();

const emit = defineEmits<{ change: [changes: Partial<DocumentFilters>]; apply: []; clear: [] }>();

function value(event: Event): string {
    return (event.target as HTMLInputElement | HTMLSelectElement).value;
}

function changeStatus(event: Event): void {
    emit('change', { status: value(event) });
    emit('apply');
}
</script>

<template>
    <form class="flex flex-wrap items-end gap-3 rounded border border-slate-200 bg-white p-2" :aria-label="t('documents.filters.label')" @submit.prevent="emit('apply')">
        <label class="flex flex-col">
            <span class="text-slate-600">{{ t('documents.filters.status') }}</span>
            <select :value="filters.status" class="rounded border border-slate-300 px-2 py-1" @change="changeStatus">
                <option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
            </select>
        </label>
        <div class="flex w-60 flex-col">
            <label :for="`${idPrefix}-party`" class="text-slate-600">{{ partyLabel }}</label>
            <div class="rounded border border-slate-300">
                <Combobox
                    :model-value="filters.partyId"
                    :input-id="`${idPrefix}-party`"
                    :label="partyLabel"
                    :placeholder="t('documents.filters.any')"
                    :options="parties"
                    @update:model-value="emit('change', { partyId: $event })"
                />
            </div>
        </div>
        <label class="flex flex-col">
            <span class="text-slate-600">{{ t('common.from') }}</span>
            <input :value="filters.from" type="date" class="rounded border border-slate-300 px-2 py-0.5" @change="emit('change', { from: value($event) })">
        </label>
        <label class="flex flex-col">
            <span class="text-slate-600">{{ t('common.to') }}</span>
            <input :value="filters.to" type="date" class="rounded border border-slate-300 px-2 py-0.5" @change="emit('change', { to: value($event) })">
        </label>
        <label class="flex grow flex-col">
            <span class="text-slate-600">{{ t('documents.filters.search') }}</span>
            <input :value="filters.q" type="search" :placeholder="t('documents.filters.search_placeholder')" class="rounded border border-slate-300 px-2 py-0.5" @input="emit('change', { q: value($event) })">
        </label>
        <button type="submit" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.apply') }}</button>
        <button type="button" class="px-2 py-1 text-blue-800 hover:underline" @click="emit('clear')">{{ t('common.clear') }}</button>
    </form>
</template>
