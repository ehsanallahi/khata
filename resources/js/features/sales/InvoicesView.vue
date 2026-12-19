<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import DocumentFiltersBar from '@/features/documents/DocumentFiltersBar.vue';
import { t } from '@/i18n';
import { errorMessage } from '@/lib/errors';
import Pager from '@/ui/Pager.vue';
import InvoiceTable from './InvoiceTable.vue';
import { useSalesStore } from './store';

/**
 * Invoices (FR-3), filtered by derived status, customer, dates and text.
 * Filters live in the store, so they survive opening an invoice and coming
 * back.
 */
const store = useSalesStore();
const session = useSessionStore();
const error = ref<unknown>(null);
const list = store.invoices;

const statuses = computed(() => [
    { value: '', label: t('documents.filters.any') },
    { value: 'draft', label: t('documents.status.draft') },
    { value: 'open', label: t('documents.filters.open') },
    { value: 'unpaid', label: t('documents.filters.unpaid') },
    { value: 'partial', label: t('documents.status.partial') },
    { value: 'overdue', label: t('documents.status.overdue') },
    { value: 'paid', label: t('documents.status.paid') },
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
            <h1 class="text-lg font-semibold">{{ t('sales.invoices.title') }}</h1>
            <RouterLink v-if="session.canWrite" :to="{ name: 'invoice-new' }" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800">
                {{ t('sales.invoices.new') }}
            </RouterLink>
        </header>

        <DocumentFiltersBar
            :filters="list.filters"
            :statuses="statuses"
            :party-label="t('sales.customer')"
            :parties="store.customerOptions"
            id-prefix="invoices"
            @change="Object.assign(list.filters, $event)"
            @apply="load(1)"
            @clear="clear"
        />

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <InvoiceTable :invoices="list.items" :loading="list.loading" />
        <Pager v-if="list.meta !== null && list.meta.last_page > 1" :meta="list.meta" @change="load" />
    </section>
</template>
