<script setup lang="ts">
import { computed } from 'vue';
import { t } from '@/i18n';
import type { DisplayStatus } from './types';

/** A document's derived status (FR-3.6), with an overdue flag beside it. */
const props = withDefaults(defineProps<{ status: DisplayStatus; overdue?: boolean }>(), { overdue: false });

const tone: Record<DisplayStatus, string> = {
    draft: 'bg-amber-100 text-amber-900',
    issued: 'bg-blue-100 text-blue-900',
    approved: 'bg-blue-100 text-blue-900',
    sent: 'bg-indigo-100 text-indigo-900',
    posted: 'bg-green-100 text-green-900',
    partial: 'bg-cyan-100 text-cyan-900',
    paid: 'bg-green-100 text-green-900',
    void: 'bg-slate-200 text-slate-700 line-through',
    reversed: 'bg-slate-200 text-slate-700',
};

const classes = computed(() => tone[props.status]);
</script>

<template>
    <span class="inline-flex gap-1">
        <span class="rounded px-1.5 text-xs font-medium whitespace-nowrap" :class="classes">{{ t(`documents.status.${status}`) }}</span>
        <span v-if="overdue" class="rounded bg-red-100 px-1.5 text-xs font-medium whitespace-nowrap text-red-900">{{ t('documents.status.overdue') }}</span>
    </span>
</template>
