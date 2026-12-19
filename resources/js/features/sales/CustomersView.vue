<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useSessionStore } from '@/features/auth/store';
import PartyFormDialog from '@/features/documents/PartyFormDialog.vue';
import type { PartyFormValues } from '@/features/documents/types';
import { t } from '@/i18n';
import type { WriteOptions } from '@/lib/api';
import { errorMessage } from '@/lib/errors';
import MoneyText from '@/ui/MoneyText.vue';
import Pager from '@/ui/Pager.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { customersApi } from './api';
import { formToCustomer } from './customerForm';
import { useSalesStore } from './store';

/** Customers with what each owes and the credit each holds, both derived. */
const store = useSalesStore();
const session = useSessionStore();
const router = useRouter();
const list = store.customers;
const error = ref<unknown>(null);
const creating = ref(false);

async function load(page = 1): Promise<void> {
    error.value = null;
    try {
        await list.load(page);
    } catch (caught) {
        error.value = caught;
    }
}

onMounted(() => void load(list.page));

let createdId: number | null = null;

async function create(values: PartyFormValues, options: WriteOptions): Promise<void> {
    createdId = (await customersApi.create(formToCustomer(values), options)).id;
}

async function onCreated(): Promise<void> {
    creating.value = false;
    store.invalidatePicker();
    if (createdId !== null) {
        await router.push({ name: 'customer', params: { id: createdId } });
    }
}
</script>

<template>
    <section class="space-y-3">
        <header class="flex items-center justify-between">
            <h1 class="text-lg font-semibold">{{ t('sales.customers.title') }}</h1>
            <button v-if="session.canWrite" type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="creating = true">
                {{ t('sales.customers.new') }}
            </button>
        </header>

        <form class="flex items-end gap-3 rounded border border-slate-200 bg-white p-2" @submit.prevent="load(1)">
            <label class="flex grow flex-col">
                <span class="text-slate-600">{{ t('documents.filters.search') }}</span>
                <input v-model="list.filters.q" type="search" :placeholder="t('documents.party.search_placeholder')" class="rounded border border-slate-300 px-2 py-0.5">
            </label>
            <label class="flex items-center gap-1.5 pb-1"><input v-model="list.filters.archived" type="checkbox" @change="load(1)"> {{ t('settings.show_archived') }}</label>
            <button type="submit" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">{{ t('common.apply') }}</button>
        </form>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <table class="w-full border-collapse bg-white" :aria-busy="list.loading">
            <caption class="sr-only">{{ t('sales.customers.title') }}</caption>
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('documents.party.name') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('documents.party.email') }}</th>
                    <th scope="col" class="w-20 px-2 py-1.5 font-medium">{{ t('documents.currency') }}</th>
                    <th scope="col" class="w-24 px-2 py-1.5 text-right font-medium">{{ t('documents.party.terms_short') }}</th>
                    <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('documents.party.outstanding') }}</th>
                    <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('documents.party.credit') }}</th>
                </tr>
            </thead>
            <tbody>
                <SkeletonRows v-if="list.loading && list.items.length === 0" :columns="6" />
                <tr v-for="customer in list.items" :key="customer.id" class="border-b border-slate-100 hover:bg-slate-50" :class="customer.is_archived ? 'text-slate-400' : ''">
                    <td class="px-2 py-1">
                        <RouterLink :to="{ name: 'customer', params: { id: customer.id } }" class="text-blue-800 hover:underline">{{ customer.name }}</RouterLink>
                        <span v-if="customer.is_archived" class="ml-1 text-xs">({{ t('settings.archived') }})</span>
                    </td>
                    <td class="px-2 py-1 text-slate-600">{{ customer.email }}</td>
                    <td class="px-2 py-1 font-mono">{{ customer.currency }}</td>
                    <td class="px-2 py-1 text-right tabular">{{ t('documents.party.days_count', { days: customer.payment_terms_days }) }}</td>
                    <td class="px-2 py-1 text-right"><MoneyText :value="customer.outstanding" blank-zero /></td>
                    <td class="px-2 py-1 text-right"><MoneyText :value="customer.credit" blank-zero /></td>
                </tr>
                <tr v-if="!list.loading && list.items.length === 0">
                    <td colspan="6" class="px-2 py-4 text-center text-slate-500">{{ t('sales.customers.empty') }}</td>
                </tr>
            </tbody>
        </table>
        <Pager v-if="list.meta !== null && list.meta.last_page > 1" :meta="list.meta" @change="load" />

        <PartyFormDialog :open="creating" kind="customer" :initial="null" :save="create" @close="creating = false" @saved="onCreated" />
    </section>
</template>
