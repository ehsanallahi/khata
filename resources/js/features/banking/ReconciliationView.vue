<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useAccountsStore } from '@/features/accounts/store';
import { useSessionStore } from '@/features/auth/store';
import { useSettingsStore } from '@/features/settings/store';
import { t } from '@/i18n';
import { errorMessage } from '@/lib/errors';
import { parseAmount, toInput } from '@/lib/money';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import MoneyText from '@/ui/MoneyText.vue';
import MatchLinePanel from './MatchLinePanel.vue';
import StatementImportDialog from './StatementImportDialog.vue';
import { bankingApi } from './api';
import type { BankStatement, Reconciliation, ReconciliationWorkspace, StatementLine } from './types';

const session = useSessionStore();
const settings = useSettingsStore();
const accountsStore = useAccountsStore();

const bankAccountId = ref<number | null>(null);
const statementId = ref<number | null>(null);
const workspace = ref<ReconciliationWorkspace | null>(null);
const statements = ref<BankStatement[]>([]);
const reconciliations = ref<Reconciliation[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
const statusFilter = ref<'all' | 'unmatched' | 'matched' | 'excluded'>('all');
const selectedLineId = ref<number | null>(null);
const selectedCandidateIds = ref<number[]>([]);
const candidateSearch = ref('');

const importOpen = ref(false);
const startOpen = ref(false);
const startDate = ref('');
const startClosing = ref('');
const starting = ref(false);
const finaliseOpen = ref(false);
const unlockTarget = ref<Reconciliation | null>(null);
const busy = ref(false);

const baseCurrency = computed(() => session.activeTenant?.base_currency ?? 'USD');
const bankAccounts = computed(() => settings.activeBankAccounts);

const filteredLines = computed(() => {
    const lines = workspace.value?.lines ?? [];
    if (statusFilter.value === 'all') {
        return lines;
    }

    return lines.filter((line) => line.status === statusFilter.value);
});

const selectedLine = computed<StatementLine | null>(() => {
    if (selectedLineId.value === null) {
        return null;
    }

    return workspace.value?.lines.find((l) => l.id === selectedLineId.value && l.status === 'unmatched') ?? null;
});

const filteredCandidates = computed(() => {
    const candidates = workspace.value?.candidates ?? [];
    const q = candidateSearch.value.trim().toLowerCase();
    if (q === '') {
        return candidates;
    }

    return candidates.filter(
        (c) =>
            c.description.toLowerCase().includes(q) ||
            (c.reference ?? '').toLowerCase().includes(q) ||
            c.date.includes(q) ||
            c.amount.formatted.toLowerCase().includes(q),
    );
});

const canFinalise = computed(() => {
    const w = workspace.value;
    if (w === null || w.reconciliation === null || w.reconciliation.status !== 'open') {
        return false;
    }

    return w.summary.unmatched === 0 && w.summary.difference?.amount === 0;
});

onMounted(async () => {
    await Promise.all([settings.ensureReference(), accountsStore.load()]);
    const first = bankAccounts.value[0];
    if (first !== undefined && bankAccountId.value === null) {
        bankAccountId.value = first.id;
    }
});

watch(bankAccountId, async (id) => {
    statementId.value = null;
    selectedLineId.value = null;
    selectedCandidateIds.value = [];
    if (id !== null) {
        await refreshAll();
    }
});

watch(statementId, async () => {
    selectedLineId.value = null;
    selectedCandidateIds.value = [];
    if (bankAccountId.value !== null) {
        await loadWorkspace();
    }
});

async function refreshAll(): Promise<void> {
    if (bankAccountId.value === null) {
        return;
    }
    loading.value = true;
    error.value = null;
    try {
        const [ws, stmts, recs] = await Promise.all([
            bankingApi.workspace(bankAccountId.value, statementId.value),
            bankingApi.statements(bankAccountId.value),
            bankingApi.reconciliations(bankAccountId.value),
        ]);
        workspace.value = ws;
        statements.value = stmts.items;
        reconciliations.value = recs.items;
        pickDefaultLine();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}

async function loadWorkspace(): Promise<void> {
    if (bankAccountId.value === null) {
        return;
    }
    loading.value = true;
    error.value = null;
    try {
        workspace.value = await bankingApi.workspace(bankAccountId.value, statementId.value);
        pickDefaultLine();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function pickDefaultLine(): void {
    const firstUnmatched = workspace.value?.lines.find((l) => l.status === 'unmatched') ?? null;
    if (selectedLine.value === null) {
        selectedLineId.value = firstUnmatched?.id ?? null;
        selectedCandidateIds.value = [];
    }
}

function selectLine(line: StatementLine): void {
    if (line.status !== 'unmatched') {
        return;
    }
    selectedLineId.value = line.id;
    selectedCandidateIds.value = [];
}

function toggleCandidate(id: number): void {
    if (selectedLine.value === null) {
        return;
    }
    const idx = selectedCandidateIds.value.indexOf(id);
    if (idx >= 0) {
        selectedCandidateIds.value = selectedCandidateIds.value.filter((x) => x !== id);
    } else {
        selectedCandidateIds.value = [...selectedCandidateIds.value, id];
    }
}

async function onLineDone(): Promise<void> {
    selectedCandidateIds.value = [];
    await refreshAll();
}

async function excludeLine(line: StatementLine): Promise<void> {
    busy.value = true;
    error.value = null;
    try {
        await bankingApi.excludeLine(line.id);
        await refreshAll();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

async function includeLine(line: StatementLine): Promise<void> {
    busy.value = true;
    error.value = null;
    try {
        await bankingApi.includeLine(line.id);
        await refreshAll();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

async function unmatchLine(line: StatementLine): Promise<void> {
    busy.value = true;
    error.value = null;
    try {
        await bankingApi.unmatchLine(line.id);
        await refreshAll();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

function openStartDialog(): void {
    const w = workspace.value;
    if (w === null) {
        return;
    }
    startDate.value = w.statement_date;
    const closing = w.summary.closing?.amount ?? 0;
    startClosing.value = toInput(closing, w.bank_account.currency);
    startOpen.value = true;
}

async function submitStart(): Promise<void> {
    const w = workspace.value;
    if (w === null || bankAccountId.value === null) {
        return;
    }
    const parsed = parseAmount(startClosing.value, w.bank_account.currency);
    if (parsed.kind !== 'amount') {
        return;
    }
    starting.value = true;
    error.value = null;
    try {
        await bankingApi.startReconciliation(bankAccountId.value, {
            statement_date: startDate.value,
            closing_balance: Number(parsed.minor),
        });
        startOpen.value = false;
        await refreshAll();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        starting.value = false;
    }
}

async function confirmFinalise(): Promise<void> {
    const rec = workspace.value?.reconciliation;
    if (rec === null || rec === undefined) {
        return;
    }
    busy.value = true;
    error.value = null;
    try {
        await bankingApi.finaliseReconciliation(rec.id);
        finaliseOpen.value = false;
        await refreshAll();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

async function confirmUnlock(): Promise<void> {
    if (unlockTarget.value === null) {
        return;
    }
    busy.value = true;
    error.value = null;
    try {
        await bankingApi.unlockReconciliation(unlockTarget.value.id);
        unlockTarget.value = null;
        await refreshAll();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

async function deleteOpenReconciliation(): Promise<void> {
    const rec = workspace.value?.reconciliation;
    if (rec === null || rec === undefined) {
        return;
    }
    busy.value = true;
    error.value = null;
    try {
        await bankingApi.deleteReconciliation(rec.id);
        await refreshAll();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

async function deleteStatement(stmt: BankStatement): Promise<void> {
    busy.value = true;
    error.value = null;
    try {
        await bankingApi.deleteStatement(stmt.id);
        if (statementId.value === stmt.id) {
            statementId.value = null;
        }
        await refreshAll();
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

function isPositiveOrZero(amount: number): boolean {
    return amount === 0;
}
</script>

<template>
    <div class="space-y-4">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-semibold text-slate-900">{{ t('banking.reconciliation.title') }}</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select
                    v-model="bankAccountId"
                    :aria-label="t('banking.reconciliation.bank_account')"
                    class="rounded border border-slate-300 bg-white px-2.5 py-1.5 text-sm"
                >
                    <option v-for="bank in bankAccounts" :key="bank.id" :value="bank.id">
                        {{ bank.name }} ({{ bank.currency }})
                    </option>
                </select>

                <select
                    v-model="statementId"
                    :aria-label="t('banking.reconciliation.statement_filter')"
                    class="rounded border border-slate-300 bg-white px-2.5 py-1.5 text-sm"
                >
                    <option :value="null">{{ t('banking.reconciliation.all_unreconciled') }}</option>
                    <option v-for="stmt in statements" :key="stmt.id" :value="stmt.id">
                        {{ stmt.filename }} ({{ stmt.period_start }} – {{ stmt.period_end }})
                    </option>
                </select>

                <button
                    type="button"
                    class="rounded border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="bankAccountId === null"
                    @click="importOpen = true"
                >
                    {{ t('banking.actions.import_csv') }}
                </button>
            </div>
        </div>

        <p v-if="bankAccounts.length === 0" class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
            {{ t('banking.reconciliation.no_bank_accounts') }}
        </p>

        <p v-if="error !== null" role="alert" class="rounded border border-rose-300 bg-rose-50 px-3 py-2 text-sm text-rose-800">
            {{ error }}
        </p>

        <template v-if="workspace !== null">
            <!-- Summary bar -->
            <div class="flex flex-wrap items-center justify-between gap-4 rounded border border-slate-300 bg-white p-3">
                <div class="flex flex-wrap gap-6 text-sm">
                    <div>
                        <div class="text-xs text-slate-500">{{ t('banking.summary.opening') }}</div>
                        <div class="font-mono font-medium">
                            <MoneyText v-if="workspace.summary.opening" :value="workspace.summary.opening" />
                            <span v-else>—</span>
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">{{ t('banking.summary.closing') }}</div>
                        <div class="font-mono font-medium">
                            <MoneyText v-if="workspace.summary.closing" :value="workspace.summary.closing" />
                            <span v-else>—</span>
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">{{ t('banking.summary.cleared') }}</div>
                        <div class="font-mono font-medium">
                            <MoneyText v-if="workspace.summary.cleared" :value="workspace.summary.cleared" />
                            <span v-else>—</span>
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">{{ t('banking.summary.difference') }}</div>
                        <div
                            class="font-mono font-semibold"
                            :class="
                                workspace.summary.difference && isPositiveOrZero(workspace.summary.difference.amount)
                                    ? 'text-emerald-700'
                                    : 'text-amber-700'
                            "
                        >
                            <MoneyText v-if="workspace.summary.difference" :value="workspace.summary.difference" />
                            <span v-else>—</span>
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">{{ t('banking.summary.ledger_balance') }}</div>
                        <div class="font-mono font-medium">
                            <MoneyText v-if="workspace.summary.ledger_balance" :value="workspace.summary.ledger_balance" />
                            <span v-else>—</span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="workspace.reconciliation === null"
                        type="button"
                        class="rounded bg-blue-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-800"
                        @click="openStartDialog"
                    >
                        {{ t('banking.actions.start_reconciliation') }}
                    </button>
                    <template v-else>
                        <button
                            type="button"
                            class="rounded border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700 hover:bg-slate-50"
                            :disabled="busy"
                            @click="deleteOpenReconciliation"
                        >
                            {{ t('banking.actions.cancel_reconciliation') }}
                        </button>
                        <button
                            type="button"
                            class="rounded bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-800 disabled:opacity-50"
                            :disabled="busy || !canFinalise"
                            @click="finaliseOpen = true"
                        >
                            {{ t('banking.actions.finalise') }}
                        </button>
                    </template>
                </div>
            </div>

            <!-- Two-column workspace -->
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                <!-- Left: statement lines -->
                <div class="space-y-2 lg:col-span-6">
                    <div class="flex items-center justify-between">
                        <div class="flex gap-1 text-xs">
                            <button
                                v-for="tab in (['all', 'unmatched', 'matched', 'excluded'] as const)"
                                :key="tab"
                                type="button"
                                class="rounded px-2.5 py-1 font-medium"
                                :class="statusFilter === tab ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 hover:bg-slate-100'"
                                @click="statusFilter = tab"
                            >
                                {{ t(`banking.filter.${tab}`) }}
                            </button>
                        </div>
                        <span class="text-xs text-slate-500">
                            {{ workspace.summary.unmatched }} {{ t('banking.filter.unmatched').toLowerCase() }} ·
                            {{ workspace.summary.matched }} {{ t('banking.filter.matched').toLowerCase() }}
                        </span>
                    </div>

                    <div class="overflow-hidden rounded border border-slate-300 bg-white">
                        <p v-if="filteredLines.length === 0" class="p-6 text-center text-sm text-slate-500">
                            {{ t('banking.reconciliation.no_lines') }}
                        </p>
                        <ul v-else class="divide-y divide-slate-200">
                            <li
                                v-for="line in filteredLines"
                                :key="line.id"
                                class="cursor-pointer px-3 py-2.5 text-sm transition-colors"
                                :class="[
                                    selectedLineId === line.id && line.status === 'unmatched' ? 'bg-blue-50' : 'hover:bg-slate-50',
                                ]"
                                @click="selectLine(line)"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs text-slate-500">{{ line.date }}</span>
                                            <span
                                                class="rounded px-1.5 py-0.5 text-[11px] font-medium"
                                                :class="
                                                    line.status === 'matched'
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : line.status === 'excluded'
                                                            ? 'bg-slate-200 text-slate-700'
                                                            : 'bg-amber-100 text-amber-800'
                                                "
                                            >
                                                {{ line.status }}
                                            </span>
                                            <span v-if="line.proposal !== null && line.status === 'unmatched'" class="rounded bg-blue-100 px-1.5 py-0.5 text-[11px] text-blue-800">
                                                {{ line.proposal.rule_name }}
                                            </span>
                                        </div>
                                        <div class="truncate font-medium text-slate-900">{{ line.description }}</div>
                                        <div v-if="line.matches.length > 0" class="mt-0.5 text-xs text-slate-600">
                                            → {{ line.matches.map((m) => `${m.date} ${m.description}`).join(', ') }}
                                        </div>
                                    </div>

                                    <div class="shrink-0 text-right">
                                        <div class="font-mono font-medium">
                                            <MoneyText :value="line.amount" />
                                        </div>
                                        <div class="mt-1 space-x-2 text-xs">
                                            <button
                                                v-if="line.status === 'matched'"
                                                type="button"
                                                class="text-rose-700 underline"
                                                :disabled="busy"
                                                @click.stop="unmatchLine(line)"
                                            >
                                                {{ t('banking.actions.unmatch') }}
                                            </button>
                                            <button
                                                v-else-if="line.status === 'excluded'"
                                                type="button"
                                                class="text-blue-700 underline"
                                                :disabled="busy"
                                                @click.stop="includeLine(line)"
                                            >
                                                {{ t('banking.actions.include') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Right: match panel + candidates -->
                <div class="space-y-4 lg:col-span-6">
                    <MatchLinePanel
                        v-if="selectedLine !== null"
                        :line="selectedLine"
                        :candidates="workspace.candidates"
                        :selected-ids="selectedCandidateIds"
                        :account-options="accountsStore.postingOptions"
                        :currency="workspace.bank_account.currency"
                        :base-currency="baseCurrency"
                        @toggle-candidate="toggleCandidate"
                        @done="onLineDone"
                        @exclude="excludeLine"
                    />
                    <div v-else class="rounded border border-slate-200 bg-white p-6 text-center text-sm text-slate-500">
                        {{ t('banking.match.select_line_hint') }}
                    </div>

                    <div class="rounded border border-slate-300 bg-white">
                        <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-3 py-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-600">
                                {{ t('banking.reconciliation.ledger_candidates') }} ({{ filteredCandidates.length }})
                            </h3>
                            <input
                                v-model="candidateSearch"
                                type="search"
                                :placeholder="t('banking.reconciliation.search_candidates')"
                                class="w-48 rounded border border-slate-300 px-2 py-1 text-xs"
                            >
                        </div>
                        <p v-if="filteredCandidates.length === 0" class="p-4 text-center text-xs text-slate-500">
                            {{ t('banking.reconciliation.no_candidates') }}
                        </p>
                        <ul v-else class="max-h-80 divide-y divide-slate-100 overflow-y-auto">
                            <li
                                v-for="c in filteredCandidates"
                                :key="c.id"
                                class="flex cursor-pointer items-center justify-between gap-2 px-3 py-2 text-xs hover:bg-slate-50"
                                :class="selectedCandidateIds.includes(c.id) ? 'bg-blue-50' : ''"
                                @click="toggleCandidate(c.id)"
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <input
                                        type="checkbox"
                                        :checked="selectedCandidateIds.includes(c.id)"
                                        :disabled="selectedLine === null"
                                        @click.stop
                                        @change="toggleCandidate(c.id)"
                                    >
                                    <div class="min-w-0">
                                        <div class="text-slate-500">{{ c.date }} {{ c.entry_number ? `#${c.entry_number}` : '' }}</div>
                                        <div class="truncate font-medium text-slate-900">{{ c.description }}</div>
                                    </div>
                                </div>
                                <div class="shrink-0 font-mono font-medium">
                                    <MoneyText :value="c.amount" />
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Statements & Past Reconciliations -->
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="rounded border border-slate-300 bg-white p-3">
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-600">{{ t('banking.statements.title') }}</h2>
                    <p v-if="statements.length === 0" class="text-xs text-slate-500">{{ t('banking.statements.empty') }}</p>
                    <ul v-else class="divide-y divide-slate-100 text-xs">
                        <li v-for="stmt in statements" :key="stmt.id" class="flex items-center justify-between py-1.5">
                            <div>
                                <span class="font-medium text-slate-800">{{ stmt.filename }}</span>
                                <span class="ml-2 text-slate-500">{{ stmt.period_start }} – {{ stmt.period_end }} ({{ stmt.line_count }})</span>
                            </div>
                            <button type="button" class="text-rose-700 underline" :disabled="busy" @click="deleteStatement(stmt)">
                                {{ t('common.delete') }}
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="rounded border border-slate-300 bg-white p-3">
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-600">{{ t('banking.history.title') }}</h2>
                    <p v-if="reconciliations.length === 0" class="text-xs text-slate-500">{{ t('banking.history.empty') }}</p>
                    <ul v-else class="divide-y divide-slate-100 text-xs">
                        <li v-for="rec in reconciliations" :key="rec.id" class="flex items-center justify-between py-1.5">
                            <div>
                                <span class="font-medium text-slate-800">{{ rec.statement_date }}</span>
                                <span class="ml-2 rounded bg-slate-100 px-1.5 py-0.5 text-[11px]">{{ rec.status }}</span>
                                <span class="ml-2 font-mono text-slate-600">{{ rec.closing_balance.formatted }}</span>
                            </div>
                            <button
                                v-if="rec.status === 'finalised'"
                                type="button"
                                class="text-blue-700 underline"
                                :disabled="busy"
                                @click="unlockTarget = rec"
                            >
                                {{ t('banking.actions.unlock') }}
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </template>

        <!-- Start Reconciliation modal -->
        <div v-if="startOpen" class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/40 p-4">
            <div role="dialog" aria-modal="true" :aria-label="t('banking.actions.start_reconciliation')" class="w-full max-w-md rounded border border-slate-300 bg-white p-4 shadow-lg">
                <h2 class="mb-3 text-base font-semibold text-slate-900">{{ t('banking.actions.start_reconciliation') }}</h2>
                <div class="space-y-3 text-sm">
                    <label class="block">
                        <span class="text-xs font-medium text-slate-700">{{ t('banking.reconciliation.statement_date') }}</span>
                        <input v-model="startDate" type="date" class="mt-1 w-full rounded border border-slate-300 px-2.5 py-1.5">
                    </label>
                    <label class="block">
                        <span class="text-xs font-medium text-slate-700">{{ t('banking.summary.closing') }}</span>
                        <input v-model="startClosing" type="text" class="mt-1 w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono">
                    </label>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded border border-slate-300 px-3 py-1.5 text-sm" @click="startOpen = false">{{ t('common.cancel') }}</button>
                    <button type="button" class="rounded bg-blue-700 px-3 py-1.5 text-sm font-medium text-white" :disabled="starting" @click="submitStart">
                        {{ t('banking.actions.start_reconciliation') }}
                    </button>
                </div>
            </div>
        </div>

        <StatementImportDialog
            v-if="bankAccountId !== null && workspace !== null"
            :open="importOpen"
            :bank-account-id="bankAccountId"
            :currency="workspace.bank_account.currency"
            @close="importOpen = false"
            @imported="refreshAll"
        />

        <ConfirmDialog
            :open="finaliseOpen"
            :title="t('banking.actions.finalise')"
            :message="t('banking.reconciliation.finalise_confirm')"
            :confirm-label="t('banking.actions.finalise')"
            :busy="busy"
            @cancel="finaliseOpen = false"
            @confirm="confirmFinalise"
        />

        <ConfirmDialog
            :open="unlockTarget !== null"
            :title="t('banking.actions.unlock')"
            :message="t('banking.reconciliation.unlock_confirm')"
            :confirm-label="t('banking.actions.unlock')"
            :busy="busy"
            @cancel="unlockTarget = null"
            @confirm="confirmUnlock"
        />
    </div>
</template>
