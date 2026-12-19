<script setup lang="ts">
import { computed } from 'vue';
import type { Money } from '@/lib/money';

/**
 * A money figure: right-aligned by its cell, tabular digits, negatives in
 * red. Zero can be blanked, as ledgers print an empty debit column.
 */
const props = withDefaults(defineProps<{ value: Money; blankZero?: boolean }>(), { blankZero: false });

const blank = computed(() => props.blankZero && props.value.amount === 0);
</script>

<template>
    <span class="tabular whitespace-nowrap" :class="value.amount < 0 ? 'text-red-700' : ''">{{ blank ? '' : value.formatted }}</span>
</template>
