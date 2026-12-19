<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { t } from '@/i18n';
import type { ComboboxOption } from './combobox';

/**
 * A type-ahead combobox (WAI-ARIA combobox with a listbox popup). The
 * journal grid's account cells are built on it (SRS §8): type part of a
 * code or name, arrow through matches, Enter or Tab to take one.
 *
 * Enter is swallowed only while the list is open, so in a grid an Enter on
 * a closed combobox still reaches the row handler.
 */
const props = withDefaults(
    defineProps<{
        modelValue: number | null;
        options: ComboboxOption[];
        inputId?: string;
        label: string;
        placeholder?: string;
        disabled?: boolean;
        invalid?: boolean;
        limit?: number;
    }>(),
    { inputId: undefined, placeholder: '', disabled: false, invalid: false, limit: 50 },
);

const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();

const input = ref<HTMLInputElement | null>(null);
const query = ref('');
const open = ref(false);
const active = ref(0);

const listId = computed(() => `${props.inputId ?? 'combobox'}-listbox`);
const selected = computed(() => props.options.find((option) => option.id === props.modelValue) ?? null);

const matches = computed<ComboboxOption[]>(() => {
    const terms = query.value.toLowerCase().split(/\s+/).filter((term) => term !== '');
    if (terms.length === 0) {
        return props.options.slice(0, props.limit);
    }

    const hits = props.options.filter((option) => terms.every((term) => option.search.includes(term)));
    const first = terms[0] ?? '';

    // Codes typed from the start rank first: "11" puts 1100, 1110 ahead of 4110.
    return hits
        .map((option, index) => ({ option, index, rank: option.search.startsWith(first) ? 0 : 1 }))
        .sort((a, b) => a.rank - b.rank || a.index - b.index)
        .slice(0, props.limit)
        .map((hit) => hit.option);
});

watch(
    selected,
    (option) => {
        if (!open.value) {
            query.value = option?.label ?? '';
        }
    },
    { immediate: true },
);

function optionId(index: number): string {
    return `${listId.value}-${index}`;
}

function show(): void {
    if (!props.disabled) {
        open.value = true;
        active.value = Math.max(0, matches.value.findIndex((option) => option.id === props.modelValue));
    }
}

function choose(option: ComboboxOption): void {
    emit('update:modelValue', option.id);
    query.value = option.label;
    open.value = false;
}

function onInput(): void {
    open.value = true;
    active.value = 0;
    if (query.value.trim() === '') {
        emit('update:modelValue', null);
    }
}

function onKeydown(event: KeyboardEvent): void {
    switch (event.key) {
        case 'ArrowDown':
            event.preventDefault();
            if (!open.value) {
                show();
            } else {
                active.value = Math.min(active.value + 1, matches.value.length - 1);
            }
            break;
        case 'ArrowUp':
            event.preventDefault();
            active.value = Math.max(active.value - 1, 0);
            break;
        case 'Enter': {
            const option = matches.value[active.value];
            if (open.value && option !== undefined) {
                event.preventDefault();
                event.stopPropagation();
                choose(option);
            }
            break;
        }
        case 'Tab': {
            // Tab takes the highlighted match and moves on, like a desktop grid.
            const option = matches.value[active.value];
            if (open.value && option !== undefined && query.value !== (selected.value?.label ?? '')) {
                choose(option);
            }
            open.value = false;
            break;
        }
        case 'Escape':
            if (open.value) {
                event.preventDefault();
                event.stopPropagation();
                open.value = false;
                query.value = selected.value?.label ?? '';
            }
            break;
    }
}

function onBlur(): void {
    open.value = false;
    // Typed text that was never turned into a choice goes back to the choice.
    query.value = selected.value?.label ?? '';
}

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="relative">
        <input
            :id="inputId"
            ref="input"
            v-model="query"
            type="text"
            role="combobox"
            autocomplete="off"
            aria-autocomplete="list"
            :aria-label="label"
            :aria-expanded="open"
            :aria-controls="listId"
            :aria-activedescendant="open && matches.length > 0 ? optionId(active) : undefined"
            :aria-invalid="invalid || undefined"
            :placeholder="placeholder"
            :disabled="disabled"
            class="w-full rounded-none border-0 bg-transparent px-1.5 py-1 outline-offset-[-2px]"
            :class="invalid ? 'bg-red-50' : ''"
            @focus="($event.target as HTMLInputElement).select()"
            @click="show"
            @input="onInput"
            @keydown="onKeydown"
            @blur="onBlur"
        >
        <ul
            v-show="open"
            :id="listId"
            role="listbox"
            :aria-label="label"
            class="absolute left-0 z-20 mt-px max-h-64 min-w-full overflow-auto border border-slate-300 bg-white py-0.5 shadow-lg"
        >
            <li
                v-for="(option, index) in matches"
                :id="optionId(index)"
                :key="option.id"
                role="option"
                :aria-selected="index === active"
                class="flex cursor-pointer justify-between gap-4 whitespace-nowrap px-2 py-0.5"
                :class="index === active ? 'bg-blue-700 text-white' : 'hover:bg-slate-100'"
                @mousedown.prevent="choose(option)"
                @mousemove="active = index"
            >
                <span>{{ option.label }}</span>
                <span v-if="option.hint" :class="index === active ? 'text-blue-100' : 'text-slate-500'">{{ option.hint }}</span>
            </li>
            <li v-if="matches.length === 0" class="px-2 py-0.5 text-slate-500">{{ t('common.no_matches') }}</li>
        </ul>
    </div>
</template>
