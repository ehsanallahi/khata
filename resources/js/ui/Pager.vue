<script setup lang="ts">
import { t } from '@/i18n';
import type { PaginationMeta } from '@/lib/jsonapi';

defineProps<{ meta: PaginationMeta }>();
const emit = defineEmits<{ change: [page: number] }>();
</script>

<template>
    <nav :aria-label="t('common.pagination')" class="flex items-center justify-between gap-4 py-2 text-slate-600">
        <span>{{ t('common.showing', { from: meta.from ?? 0, to: meta.to ?? 0, total: meta.total }) }}</span>
        <span class="flex items-center gap-2">
            <button
                type="button"
                class="rounded border border-slate-300 px-2 py-0.5 hover:bg-slate-100 disabled:opacity-40"
                :disabled="meta.current_page <= 1"
                @click="emit('change', meta.current_page - 1)"
            >
                {{ t('common.previous') }}
            </button>
            <span>{{ t('common.page_of', { page: meta.current_page, pages: meta.last_page }) }}</span>
            <button
                type="button"
                class="rounded border border-slate-300 px-2 py-0.5 hover:bg-slate-100 disabled:opacity-40"
                :disabled="meta.current_page >= meta.last_page"
                @click="emit('change', meta.current_page + 1)"
            >
                {{ t('common.next') }}
            </button>
        </span>
    </nav>
</template>
