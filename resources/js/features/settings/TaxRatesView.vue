<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useAccountsStore } from '@/features/accounts/store';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { errorMessage, fieldError } from '@/lib/errors';
import Combobox from '@/ui/Combobox.vue';
import FormDialog from '@/ui/FormDialog.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import { useSettingsStore } from './store';
import type { TaxRate } from './types';

/**
 * Tax rates (FR-3.1, FR-4.1). Lines copy the rate when a document is saved,
 * so changing a rate never rewrites an issued document. A rate in use is
 * archived, not deleted. Accounts default to the system tax accounts.
 */
const store = useSettingsStore();
const accounts = useAccountsStore();
const session = useSessionStore();

const loaded = ref(false);
const loadError = ref<unknown>(null);
const showArchived = ref(false);

const editing = ref<TaxRate | null>(null);
const open = ref(false);
const saving = ref(false);
const error = ref<unknown>(null);
const form = reactive({ name: '', rate: '', collected: null as number | null, paid: null as number | null });
let key = newIdempotencyKey();

onMounted(async () => {
    try {
        await Promise.all([store.loadTaxRates(), accounts.ensureLoaded()]);
    } catch (caught) {
        loadError.value = caught;
    } finally {
        loaded.value = true;
    }
});

const rows = computed(() => store.taxRates.filter((rate) => showArchived.value || !rate.is_archived));
const accountName = (id: number | null): string => {
    const account = id === null ? undefined : accounts.byId.get(id);

    return account === undefined ? t('settings.tax_rates.default_account') : `${account.code} · ${account.name}`;
};

function edit(rate: TaxRate | null): void {
    editing.value = rate;
    form.name = rate?.name ?? '';
    form.rate = rate === null ? '' : rate.rate.replace(/\.?0+$/, '');
    form.collected = rate?.collected_account_id ?? null;
    form.paid = rate?.paid_account_id ?? null;
    error.value = null;
    key = newIdempotencyKey();
    open.value = true;
}

async function save(): Promise<void> {
    saving.value = true;
    error.value = null;
    try {
        await store.saveTaxRate(
            editing.value?.id ?? null,
            { name: form.name.trim(), rate: form.rate.trim(), collected_account_id: form.collected, paid_account_id: form.paid },
            { idempotencyKey: key },
        );
        open.value = false;
    } catch (caught) {
        error.value = caught;
    } finally {
        saving.value = false;
    }
}

async function toggleArchived(rate: TaxRate): Promise<void> {
    loadError.value = null;
    try {
        await store.saveTaxRate(rate.id, { is_archived: !rate.is_archived });
    } catch (caught) {
        loadError.value = caught;
    }
}
</script>

<template>
    <section class="max-w-4xl space-y-3">
        <header class="flex items-center justify-between">
            <h1 class="text-lg font-semibold">{{ t('settings.tax_rates.title') }}</h1>
            <div class="flex items-center gap-3">
                <label class="flex items-center gap-1.5"><input v-model="showArchived" type="checkbox"> {{ t('settings.show_archived') }}</label>
                <button v-if="session.canWrite" type="button" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800" @click="edit(null)">
                    {{ t('settings.tax_rates.new') }}
                </button>
            </div>
        </header>
        <p class="text-slate-600">{{ t('settings.tax_rates.help') }}</p>
        <p v-if="loadError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(loadError) }}</p>

        <table class="w-full border-collapse bg-white">
            <caption class="sr-only">{{ t('settings.tax_rates.title') }}</caption>
            <thead class="border-b border-slate-300 text-left text-slate-600">
                <tr>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('settings.name') }}</th>
                    <th scope="col" class="w-24 px-2 py-1.5 text-right font-medium">{{ t('settings.tax_rates.rate') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('settings.tax_rates.collected_account') }}</th>
                    <th scope="col" class="px-2 py-1.5 font-medium">{{ t('settings.tax_rates.paid_account') }}</th>
                    <th v-if="session.canWrite" scope="col" class="w-40 px-2 py-1.5"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <SkeletonRows v-if="!loaded" :columns="5" :rows="3" />
                <tr v-for="rate in rows" v-else :key="rate.id" class="border-b border-slate-100" :class="rate.is_archived ? 'text-slate-400' : ''">
                    <td class="px-2 py-1">{{ rate.name }} <span v-if="rate.is_archived" class="text-xs">({{ t('settings.archived') }})</span></td>
                    <td class="px-2 py-1 text-right tabular">{{ rate.rate.replace(/\.?0+$/, '') }}%</td>
                    <td class="px-2 py-1">{{ accountName(rate.collected_account_id) }}</td>
                    <td class="px-2 py-1">{{ accountName(rate.paid_account_id) }}</td>
                    <td v-if="session.canWrite" class="px-2 py-1 text-right whitespace-nowrap">
                        <button type="button" class="px-1.5 text-blue-800 hover:underline" @click="edit(rate)">{{ t('common.edit') }}</button>
                        <button type="button" class="px-1.5 text-blue-800 hover:underline" @click="toggleArchived(rate)">
                            {{ rate.is_archived ? t('settings.restore') : t('settings.archive') }}
                        </button>
                    </td>
                </tr>
                <tr v-if="loaded && rows.length === 0">
                    <td colspan="5" class="px-2 py-4 text-center text-slate-500">{{ t('settings.tax_rates.empty') }}</td>
                </tr>
            </tbody>
        </table>

        <FormDialog
            :open="open"
            :title="editing === null ? t('settings.tax_rates.new') : t('settings.tax_rates.edit', { name: editing.name })"
            :saving="saving"
            :error="error === null ? null : errorMessage(error)"
            @submit="save"
            @cancel="open = false"
        >
            <div class="grid grid-cols-[9rem_1fr] items-center gap-x-3 gap-y-2">
                <label for="tax-name">{{ t('settings.name') }}</label>
                <div>
                    <input id="tax-name" v-model="form.name" required maxlength="100" class="w-full rounded border border-slate-300 px-2 py-1" :aria-invalid="fieldError(error, 'name') !== null || undefined">
                    <p v-if="fieldError(error, 'name')" class="text-red-700">{{ fieldError(error, 'name') }}</p>
                </div>
                <label for="tax-rate">{{ t('settings.tax_rates.rate_percent') }}</label>
                <div>
                    <input id="tax-rate" v-model="form.rate" required inputmode="decimal" class="w-28 rounded border border-slate-300 px-2 py-1 text-right tabular" :aria-invalid="fieldError(error, 'rate') !== null || undefined">
                    <p v-if="fieldError(error, 'rate')" class="text-red-700">{{ fieldError(error, 'rate') }}</p>
                    <p v-if="editing !== null" class="text-slate-500">{{ t('settings.tax_rates.rate_change_hint') }}</p>
                </div>
                <label for="tax-collected">{{ t('settings.tax_rates.collected_account') }}</label>
                <div class="rounded border border-slate-300">
                    <Combobox v-model="form.collected" input-id="tax-collected" :label="t('settings.tax_rates.collected_account')" :placeholder="t('settings.tax_rates.default_account')" :options="accounts.postingOptions" />
                </div>
                <label for="tax-paid">{{ t('settings.tax_rates.paid_account') }}</label>
                <div class="rounded border border-slate-300">
                    <Combobox v-model="form.paid" input-id="tax-paid" :label="t('settings.tax_rates.paid_account')" :placeholder="t('settings.tax_rates.default_account')" :options="accounts.postingOptions" />
                </div>
            </div>
        </FormDialog>
    </section>
</template>
