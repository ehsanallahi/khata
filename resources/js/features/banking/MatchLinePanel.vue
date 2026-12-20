<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { t } from '@/i18n';
import { errorMessage } from '@/lib/errors';
import { formatMoney } from '@/lib/money';
import { createRequestKeys } from '@/lib/requestKeys';
import type { ComboboxOption } from '@/ui/combobox';
import Combobox from '@/ui/Combobox.vue';
import MoneyText from '@/ui/MoneyText.vue';
import { bankingApi } from './api';
import type { JournalLineCandidate, MatchSuggestion, StatementLine } from './types';

const props = defineProps<{
    line: StatementLine;
    candidates: JournalLineCandidate[];
    selectedIds: number[];
    accountOptions: ComboboxOption[];
    currency: string;
    baseCurrency: string;
}>();

const emit = defineEmits<{
    'toggle-candidate': [id: number];
    done: [];
    exclude: [line: StatementLine];
}>();

const suggestions = ref<MatchSuggestion[]>([]);
const loadingSuggestions = ref(false);
const submitting = ref(false);
const error = ref<string | null>(null);
const accountId = ref<number | null>(null);
const description = ref('');
const fxRate = ref('');
// One key per distinct request on this line; see createRequestKeys.
const { keyFor, reset: resetKeys } = createRequestKeys();

const isForeign = computed(() => props.currency !== props.baseCurrency);

const selectedCandidates = computed(() => {
    const selected = new Set(props.selectedIds);

    return props.candidates.filter((c) => selected.has(c.id));
});

const selectedTotal = computed(() => selectedCandidates.value.reduce((sum, c) => sum + c.amount.amount, 0));
const remainder = computed(() => props.line.amount.amount - selectedTotal.value);

watch(
    () => props.line.id,
    async () => {
        error.value = null;
        resetKeys();
        accountId.value = props.line.proposal?.account?.id ?? null;
        description.value = props.line.proposal?.description ?? props.line.description;
        fxRate.value = '';
        await loadSuggestions();
    },
    { immediate: true },
);

async function loadSuggestions(): Promise<void> {
    loadingSuggestions.value = true;
    try {
        suggestions.value = await bankingApi.suggestions(props.line.id);
    } catch {
        suggestions.value = [];
    } finally {
        loadingSuggestions.value = false;
    }
}

async function applySuggestion(suggestion: MatchSuggestion): Promise<void> {
    submitting.value = true;
    error.value = null;
    try {
        const body = { journal_line_ids: suggestion.journal_line_ids };
        await bankingApi.matchLine(props.line.id, body, { idempotencyKey: keyFor(['match', body]) });
        emit('done');
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        submitting.value = false;
    }
}

async function submitManual(): Promise<void> {
    submitting.value = true;
    error.value = null;
    try {
        const needsEntry = props.selectedIds.length === 0 || remainder.value !== 0;
        const remainderPayload = needsEntry && accountId.value !== null
            ? {
                  account_id: accountId.value,
                  description: description.value.trim() || null,
                  fx_rate: isForeign.value && fxRate.value.trim() !== '' ? fxRate.value.trim() : null,
                  rule_id: props.line.proposal?.rule_id ?? null,
              }
            : null;

        if (props.selectedIds.length === 0) {
            if (remainderPayload === null) {
                return;
            }
            await bankingApi.createEntry(props.line.id, remainderPayload, { idempotencyKey: keyFor(['entry', remainderPayload]) });
        } else {
            const body = { journal_line_ids: props.selectedIds, remainder: remainderPayload };
            await bankingApi.matchLine(props.line.id, body, { idempotencyKey: keyFor(['match', body]) });
        }
        emit('done');
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="space-y-4 rounded border border-slate-300 bg-white p-4">
        <div class="flex items-start justify-between gap-2 border-b border-slate-200 pb-3">
            <div>
                <div class="text-xs text-slate-500">{{ line.date }} {{ line.reference ? `· ${line.reference}` : '' }}</div>
                <div class="font-medium text-slate-900">{{ line.description }}</div>
            </div>
            <div class="text-right">
                <div class="font-mono text-base font-semibold">
                    <MoneyText :value="line.amount" />
                </div>
                <button
                    type="button"
                    class="mt-1 text-xs text-slate-600 underline hover:text-slate-900"
                    :disabled="submitting"
                    @click="emit('exclude', line)"
                >
                    {{ t('banking.actions.exclude') }}
                </button>
            </div>
        </div>

        <p v-if="error !== null" role="alert" class="rounded border border-rose-300 bg-rose-50 px-3 py-2 text-sm text-rose-800">
            {{ error }}
        </p>

        <!-- Suggestions -->
        <div>
            <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ t('banking.match.suggestions') }}</h3>
            <p v-if="loadingSuggestions" class="text-xs text-slate-500">{{ t('common.loading') }}</p>
            <p v-else-if="suggestions.length === 0" class="text-xs text-slate-500">{{ t('banking.match.no_suggestions') }}</p>
            <div v-else class="space-y-1.5">
                <div
                    v-for="(s, idx) in suggestions"
                    :key="idx"
                    class="flex items-center justify-between gap-2 rounded border border-slate-200 bg-slate-50 px-2.5 py-2 text-xs"
                >
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span
                                class="rounded px-1.5 py-0.5 text-[11px] font-medium"
                                :class="
                                    s.confidence === 'high'
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : s.confidence === 'medium'
                                            ? 'bg-amber-100 text-amber-800'
                                            : 'bg-slate-200 text-slate-700'
                                "
                            >
                                {{ s.confidence }}
                            </span>
                            <span class="truncate font-medium text-slate-800">
                                {{ s.lines.map((l) => `${l.date} ${l.description}`).join(' + ') }}
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="shrink-0 rounded bg-blue-700 px-2.5 py-1 text-xs font-medium text-white hover:bg-blue-800 disabled:opacity-50"
                        :disabled="submitting"
                        @click="applySuggestion(s)"
                    >
                        {{ t('banking.actions.match') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Manual selection + remainder / create entry -->
        <div class="space-y-3 border-t border-slate-200 pt-3">
            <div class="flex items-center justify-between text-xs">
                <span class="font-semibold uppercase tracking-wide text-slate-500">{{ t('banking.match.manual_heading') }}</span>
                <span class="font-mono text-slate-700">
                    {{ t('banking.match.selected_sum') }}: {{ formatMoney(selectedTotal, currency) }} ·
                    {{ t('banking.match.remainder') }}: {{ formatMoney(remainder, currency) }}
                </span>
            </div>

            <div v-if="selectedIds.length === 0 || remainder !== 0" class="space-y-2 rounded border border-slate-200 bg-slate-50 p-3">
                <div class="text-xs font-medium text-slate-700">
                    {{ selectedIds.length === 0 ? t('banking.match.create_entry_title') : t('banking.match.split_remainder_title') }}
                    <span v-if="line.proposal !== null" class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-[11px] text-blue-800">
                        {{ line.proposal.rule_name }}
                    </span>
                </div>

                <div>
                    <label class="mb-1 block text-xs text-slate-600" for="banking-target-account">{{ t('banking.match.account') }}</label>
                    <Combobox
                        v-model="accountId"
                        input-id="banking-target-account"
                        :options="accountOptions"
                        :label="t('banking.match.account')"
                        :placeholder="t('banking.match.account_placeholder')"
                    />
                </div>

                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <label class="block">
                        <span class="text-xs text-slate-600">{{ t('common.description') }}</span>
                        <input v-model="description" type="text" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1 text-sm">
                    </label>
                    <label v-if="isForeign" class="block">
                        <span class="text-xs text-slate-600">{{ t('banking.match.fx_rate') }}</span>
                        <input v-model="fxRate" type="text" placeholder="1.0000" class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1 text-sm">
                    </label>
                </div>
            </div>

            <div class="flex justify-end">
                <button
                    type="button"
                    class="rounded bg-blue-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-800 disabled:opacity-50"
                    :disabled="submitting || ((selectedIds.length === 0 || remainder !== 0) && accountId === null)"
                    @click="submitManual"
                >
                    {{
                        selectedIds.length === 0
                            ? t('banking.actions.create_entry')
                            : remainder === 0
                                ? t('banking.actions.match')
                                : t('banking.actions.match_with_split')
                    }}
                </button>
            </div>
        </div>
    </div>
</template>
