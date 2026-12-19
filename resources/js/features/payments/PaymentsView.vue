<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { errorMessage } from '@/lib/errors';
import Pager from '@/ui/Pager.vue';
import PaymentDialog from './PaymentDialog.vue';
import PaymentTable from './PaymentTable.vue';
import { usePaymentsStore } from './store';
import type { Payment, PaymentDirection } from './types';

/** Payments received and made (FR-5). A payment is reversed, never edited or deleted. */
const store = usePaymentsStore();
const session = useSessionStore();
const router = useRouter();
const list = store.list;
const error = ref<unknown>(null);
const recording = ref<PaymentDirection | null>(null);

async function load(page = 1): Promise<void> {
    error.value = null;
    try {
        await list.load(page);
    } catch (caught) {
        error.value = caught;
    }
}

onMounted(() => void load(list.page));

function clear(): void {
    list.reset();
    void load(1);
}

async function onRecorded(payment: Payment): Promise<void> {
    recording.value = null;
    await router.push({ name: 'payment', params: { id: payment.id } });
}
</script>

<template>
    <section class="space-y-3">
        <header class="flex items-center justify-between">
            <h1 class="text-lg font-semibold">{{ t('payments.title') }}</h1>
            <div v-if="session.canWrite" class="flex gap-2">
                <button type="button" class="rounded border border-blue-700 px-3 py-1 font-medium text-blue-800 hover:bg-blue-50" @click="recording = 'made'">{{ t('payments.make') }}</button>
                <button type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="recording = 'received'">{{ t('payments.receive') }}</button>
            </div>
        </header>

        <form class="flex flex-wrap items-end gap-3 rounded border border-slate-200 bg-white p-2" :aria-label="t('documents.filters.label')" @submit.prevent="load(1)">
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('payments.direction') }}</span>
                <select v-model="list.filters.direction" class="rounded border border-slate-300 px-2 py-1" @change="load(1)">
                    <option value="">{{ t('documents.filters.any') }}</option>
                    <option value="received">{{ t('payments.directions.received') }}</option>
                    <option value="made">{{ t('payments.directions.made') }}</option>
                </select>
            </label>
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('documents.filters.status') }}</span>
                <select v-model="list.filters.status" class="rounded border border-slate-300 px-2 py-1" @change="load(1)">
                    <option value="">{{ t('documents.filters.any') }}</option>
                    <option value="posted">{{ t('payments.status.posted') }}</option>
                    <option value="reversed">{{ t('payments.status.reversed') }}</option>
                </select>
            </label>
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('common.from') }}</span>
                <input v-model="list.filters.from" type="date" class="rounded border border-slate-300 px-2 py-0.5">
            </label>
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('common.to') }}</span>
                <input v-model="list.filters.to" type="date" class="rounded border border-slate-300 px-2 py-0.5">
            </label>
            <label class="flex grow flex-col">
                <span class="text-slate-600">{{ t('documents.filters.search') }}</span>
                <input v-model="list.filters.q" type="search" :placeholder="t('payments.search_placeholder')" class="rounded border border-slate-300 px-2 py-0.5">
            </label>
            <button type="submit" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.apply') }}</button>
            <button type="button" class="px-2 py-1 text-blue-800 hover:underline" @click="clear">{{ t('common.clear') }}</button>
        </form>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>
        <PaymentTable :payments="list.items" :loading="list.loading" />
        <Pager v-if="list.meta !== null && list.meta.last_page > 1" :meta="list.meta" @change="load" />

        <PaymentDialog :open="recording !== null" :direction="recording ?? 'received'" @close="recording = null" @recorded="onRecorded" />
    </section>
</template>
