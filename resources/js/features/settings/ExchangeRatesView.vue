<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { formatDate, todayIn } from '@/lib/dates';
import { errorMessage, fieldError } from '@/lib/errors';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { useSettingsStore } from './store';

/**
 * Exchange rates (FR-8.2): one rate per currency per day, recorded and never
 * overwritten. A document in a foreign currency takes the latest rate on or
 * before its date unless one is typed on the document.
 */
const store = useSettingsStore();
const session = useSessionStore();

const loaded = ref(false);
const loadError = ref<unknown>(null);
const saving = ref(false);
const error = ref<unknown>(null);
const saved = ref(false);
const base = computed(() => session.activeTenant?.base_currency ?? 'USD');
const form = reactive({ currency: '', rate: '', date: todayIn(session.activeTenant?.timezone ?? 'UTC') });
let key = newIdempotencyKey();

onMounted(async () => {
    try {
        await store.loadExchangeRates();
    } catch (caught) {
        loadError.value = caught;
    } finally {
        loaded.value = true;
    }
});

async function record(): Promise<void> {
    saving.value = true;
    error.value = null;
    saved.value = false;
    try {
        await store.recordExchangeRate({ currency: form.currency.trim().toUpperCase(), rate: form.rate.trim(), rate_date: form.date }, { idempotencyKey: key });
        key = newIdempotencyKey();
        form.rate = '';
        saved.value = true;
    } catch (caught) {
        error.value = caught;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <section class="max-w-3xl space-y-3">
        <h1 class="text-lg font-semibold">{{ t('settings.exchange_rates.title') }}</h1>
        <p class="text-slate-600">{{ t('settings.exchange_rates.help', { base }) }}</p>

        <form v-if="session.canWrite" class="flex flex-wrap items-end gap-3 rounded border border-slate-200 bg-white p-2" novalidate @submit.prevent="record">
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('settings.currency') }}</span>
                <input v-model="form.currency" required maxlength="3" placeholder="EUR" class="w-20 rounded border border-slate-300 px-2 py-0.5 font-mono uppercase" :aria-invalid="fieldError(error, 'currency') !== null || undefined">
            </label>
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('settings.exchange_rates.rate_in', { base }) }}</span>
                <input v-model="form.rate" required inputmode="decimal" class="w-32 rounded border border-slate-300 px-2 py-0.5 text-right tabular" :aria-invalid="fieldError(error, 'rate') !== null || undefined">
            </label>
            <label class="flex flex-col">
                <span class="text-slate-600">{{ t('settings.exchange_rates.date') }}</span>
                <input v-model="form.date" type="date" required class="rounded border border-slate-300 px-2 py-0.5" :aria-invalid="fieldError(error, 'rate_date') !== null || undefined">
            </label>
            <button type="submit" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800 disabled:opacity-60" :disabled="saving">
                {{ saving ? t('common.saving') : t('settings.exchange_rates.record') }}
            </button>
            <p v-if="error !== null" role="alert" class="w-full text-red-700">
                {{ fieldError(error, 'currency') ?? fieldError(error, 'rate') ?? fieldError(error, 'rate_date') ?? errorMessage(error) }}
            </p>
            <p v-else-if="saved" role="status" class="w-full text-green-800">{{ t('settings.exchange_rates.recorded') }}</p>
        </form>

        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>

        <table class="w-full border-collapse bg-white">
            <caption class="sr-only">{{ t('settings.exchange_rates.title') }}</caption>
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="w-32 px-2 py-1.5 font-medium">{{ t('settings.exchange_rates.date') }}</th>
                    <th scope="col" class="w-24 px-2 py-1.5 font-medium">{{ t('settings.currency') }}</th>
                    <th scope="col" class="px-2 py-1.5 text-right font-medium">{{ t('settings.exchange_rates.rate_in', { base }) }}</th>
                </tr>
            </thead>
            <tbody>
                <SkeletonRows v-if="!loaded" :columns="3" :rows="4" />
                <tr v-for="rate in store.exchangeRates" v-else :key="rate.id" class="border-b border-slate-100">
                    <td class="px-2 py-1">{{ formatDate(rate.rate_date) }}</td>
                    <td class="px-2 py-1 font-mono">{{ rate.base }}</td>
                    <td class="px-2 py-1 text-right tabular">{{ t('settings.exchange_rates.reads', { currency: rate.base, rate: rate.rate, base: rate.quote }) }}</td>
                </tr>
                <tr v-if="loaded && store.exchangeRates.length === 0">
                    <td colspan="3" class="px-2 py-4 text-center text-slate-500">{{ t('settings.exchange_rates.empty') }}</td>
                </tr>
            </tbody>
        </table>
    </section>
</template>
