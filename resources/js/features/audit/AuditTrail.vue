<script setup lang="ts">
import { ref, watch } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { api } from '@/lib/api';
import { formatDateTime } from '@/lib/dates';
import { errorMessage } from '@/lib/errors';
import { queryString, type PaginatedDocument } from '@/lib/jsonapi';
import type { AuditableType, AuditLogResource } from './types';

/**
 * A record's history from the append-only audit log (FR-8.5): who did
 * what, when, and which fields changed.
 */
const props = defineProps<{ type: AuditableType; id: number; refreshKey?: number }>();

const session = useSessionStore();
const logs = ref<AuditLogResource[]>([]);
const error = ref<unknown>(null);

async function load(): Promise<void> {
    error.value = null;
    try {
        const document = await api.get<PaginatedDocument<AuditLogResource>>(
            `/audit-logs${queryString({ auditable_type: props.type, auditable_id: props.id, per_page: 50 })}`,
        );
        logs.value = document.data;
    } catch (caught) {
        error.value = caught;
    }
}

watch(() => [props.type, props.id, props.refreshKey], load, { immediate: true });

/** Top-level fields whose value differs between before and after. */
function changed(log: AuditLogResource): string[] {
    const { before, after } = log.attributes;
    if (before === null || after === null) {
        return [];
    }

    return Object.keys(after).filter((key) => JSON.stringify(before[key]) !== JSON.stringify(after[key]));
}
</script>

<template>
    <section :aria-label="t('audit.title')" class="space-y-1">
        <h2 class="font-semibold">{{ t('audit.title') }}</h2>
        <p v-if="error !== null" role="alert" class="text-red-700">{{ errorMessage(error) }}</p>
        <ol class="space-y-1">
            <li v-for="log in logs" :key="log.id" class="flex flex-wrap gap-x-2 text-slate-700">
                <span class="font-medium">{{ t(`audit.event.${log.attributes.event}`) }}</span>
                <span>{{ log.attributes.user?.name ?? t('audit.system') }}</span>
                <time :datetime="log.attributes.created_at" class="text-slate-500">
                    {{ formatDateTime(log.attributes.created_at, session.activeTenant?.timezone ?? 'UTC') }}
                </time>
                <span v-if="changed(log).length > 0" class="text-slate-500">
                    {{ t('audit.changed', { fields: changed(log).join(', ') }) }}
                </span>
            </li>
        </ol>
    </section>
</template>
