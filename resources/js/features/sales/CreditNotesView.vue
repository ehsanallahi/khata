<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import DocumentFiltersBar from '@/features/documents/DocumentFiltersBar.vue';
import { t } from '@/i18n';
import { errorMessage } from '@/lib/errors';
import Pager from '@/ui/Pager.vue';
import CreditNoteTable from './CreditNoteTable.vue';
import { useSalesStore } from './store';

/** Credit notes (FR-3.5); "open" lists those with credit still to apply. */
const store = useSalesStore();
const session = useSessionStore();
const list = store.creditNotes;
const error = ref<unknown>(null);

const statuses = computed(() => [
    { value: '', label: t('documents.filters.any') },
    { value: 'draft', label: t('documents.status.draft') },
    { value: 'issued', label: t('documents.status.issued') },
    { value: 'open', label: t('sales.credit_notes.filter_open') },
    { value: 'void', label: t('documents.status.void') },
]);

async function load(page = 1): Promise<void> {
    error.value = null;
    try {
        await list.load(page);
    } catch (caught) {
        error.value = caught;
    }
}

onMounted(() => {
    void store.ensurePicker();
    void load(list.page);
});

function clear(): void {
    list.reset();
    void load(1);
}
</script>

<template>
    <section class="space-y-3">
        <header class="flex items-center justify-between">
            <h1 class="text-lg font-semibold">{{ t('sales.credit_notes.title') }}</h1>
            <RouterLink v-if="session.canWrite" :to="{ name: 'credit-note-new' }" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800">
                {{ t('sales.credit_notes.new') }}
            </RouterLink>
        </header>

        <DocumentFiltersBar
            :filters="list.filters"
            :statuses="statuses"
            :party-label="t('sales.customer')"
            :parties="store.customerOptions"
            id-prefix="credit-notes"
            @change="Object.assign(list.filters, $event)"
            @apply="load(1)"
            @clear="clear"
        />

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>
        <CreditNoteTable :credit-notes="list.items" :loading="list.loading" />
        <Pager v-if="list.meta !== null && list.meta.last_page > 1" :meta="list.meta" @change="load" />
    </section>
</template>
