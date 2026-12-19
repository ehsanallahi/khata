<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRouter } from 'vue-router';
import { useAccountsStore } from '@/features/accounts/store';
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';
import { todayIn } from '@/lib/dates';
import { errorMessage, fieldError } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import EntryGrid from './EntryGrid.vue';
import { journalApi } from './api';
import { canSave, emptyLines, fromEntry, toPayloadLines, type GridLine } from './grid';
import type { EntryPayload } from './types';

/**
 * New and draft entries (FR-2.1, FR-2.2). Save keeps a draft; "Save and
 * post" saves, confirms, then posts — posting waits for the server and can
 * only be undone by a reversal (SRS §8 Behaviour).
 *
 * Ctrl+S saves the draft. Leaving with unsaved changes asks first.
 */
const props = defineProps<{ id: number | null }>();

const router = useRouter();
const session = useSessionStore();
const accounts = useAccountsStore();

const currency = computed(() => session.activeTenant?.base_currency ?? 'USD');
const timezone = computed(() => session.activeTenant?.timezone ?? 'UTC');

const entryDate = ref(todayIn(timezone.value));
const description = ref('');
const reference = ref('');
const lines = ref<GridLine[]>(emptyLines(2));

// The draft's id once it exists. Starts as the route's id; set by the first
// save of a new entry, so later saves update that draft instead of adding one.
const draftId = ref<number | null>(props.id);

const loading = ref(props.id !== null);
const saving = ref(false);
const attempted = ref(false);
const error = ref<unknown>(null);
const confirmPost = ref(false);
const savedSnapshot = ref('');

// One key per attempt at an action: a retry after a network failure reuses
// it, so a request that did reach the server is not applied twice.
let saveKey = newIdempotencyKey();
let postKey = newIdempotencyKey();

const snapshot = computed(() =>
    JSON.stringify({ d: entryDate.value, s: description.value, r: reference.value, l: toPayloadLines(lines.value, currency.value) }),
);
const dirty = computed(() => snapshot.value !== savedSnapshot.value);
const balancedAndComplete = computed(() => canSave(lines.value, currency.value));
const headerComplete = computed(() => entryDate.value !== '' && description.value.trim() !== '');

onMounted(async () => {
    try {
        await accounts.ensureLoaded();
        if (props.id !== null) {
            const entry = await journalApi.get(props.id);
            if (entry.status === 'posted') {
                await router.replace({ name: 'journal-entry', params: { id: entry.id } });
                return;
            }
            entryDate.value = entry.entry_date;
            description.value = entry.description;
            reference.value = entry.reference ?? '';
            lines.value = fromEntry(entry);
        }
    } catch (caught) {
        error.value = caught;
    } finally {
        loading.value = false;
        savedSnapshot.value = snapshot.value;
    }
});

// A changed form is a new action: it gets a new key.
watch(snapshot, () => {
    saveKey = newIdempotencyKey();
});

function payload(): EntryPayload {
    return {
        entry_date: entryDate.value,
        description: description.value.trim(),
        reference: reference.value.trim() === '' ? null : reference.value.trim(),
        lines: toPayloadLines(lines.value, currency.value),
    };
}

async function saveDraft(): Promise<number | null> {
    attempted.value = true;
    if (!balancedAndComplete.value || !headerComplete.value) {
        return null;
    }

    saving.value = true;
    error.value = null;
    try {
        const entry =
            draftId.value === null
                ? await journalApi.create(payload(), { idempotencyKey: saveKey })
                : await journalApi.update(draftId.value, payload(), { idempotencyKey: saveKey });
        draftId.value = entry.id;
        savedSnapshot.value = snapshot.value;

        return entry.id;
    } catch (caught) {
        error.value = caught;

        return null;
    } finally {
        saving.value = false;
    }
}

async function onSave(): Promise<void> {
    const id = await saveDraft();
    if (id !== null) {
        await router.push({ name: 'journal-entry', params: { id } });
    }
}

function onSaveAndPost(): void {
    attempted.value = true;
    if (balancedAndComplete.value && headerComplete.value) {
        confirmPost.value = true;
    }
}

async function post(): Promise<void> {
    const id = await saveDraft();
    if (id === null) {
        confirmPost.value = false;
        return;
    }

    saving.value = true;
    try {
        await journalApi.post(id, { idempotencyKey: postKey });
        postKey = newIdempotencyKey();
        confirmPost.value = false;
        await router.push({ name: 'journal-entry', params: { id } });
    } catch (caught) {
        // The draft is saved (draftId is set); stay here with the error so the
        // user can fix the date or reopen the period and try again.
        error.value = caught;
        confirmPost.value = false;
    } finally {
        saving.value = false;
    }
}

function onKeydown(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        event.preventDefault();
        if (!saving.value) {
            void onSave();
        }
    }
}

// SRS §8: unsaved-changes guard on every editor route.
onBeforeRouteLeave(() => (dirty.value && !saving.value ? window.confirm(t('common.unsaved_confirm')) : true));

function beforeUnload(event: BeforeUnloadEvent): void {
    if (dirty.value) {
        event.preventDefault();
    }
}

onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));

const blockedReason = computed(() => {
    if (!headerComplete.value) {
        return t('journal.editor.needs_header');
    }
    if (!balancedAndComplete.value) {
        return t('journal.editor.needs_balance');
    }

    return null;
});
</script>

<template>
    <section class="space-y-3" @keydown="onKeydown">
        <header class="flex items-center justify-between">
            <div>
                <RouterLink :to="{ name: 'journal' }" class="text-blue-800 hover:underline">{{ t('journal.title') }}</RouterLink>
                <h1 class="text-lg font-semibold">{{ id === null ? t('journal.editor.new_title') : t('journal.editor.edit_title') }}</h1>
            </div>
            <span v-if="dirty" class="text-slate-500">{{ t('common.unsaved') }}</span>
        </header>

        <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">{{ errorMessage(error) }}</p>

        <form v-if="!loading" class="space-y-3" novalidate @submit.prevent="onSave">
            <div class="grid max-w-3xl grid-cols-[auto_10rem_auto_1fr] items-center gap-x-3 gap-y-2">
                <label for="entry-date">{{ t('journal.date') }}</label>
                <input
                    id="entry-date"
                    v-model="entryDate"
                    type="date"
                    required
                    class="rounded border border-slate-300 px-2 py-1"
                    :aria-invalid="fieldError(error, 'entry_date') !== null || (attempted && entryDate === '') || undefined"
                >
                <label for="entry-reference">{{ t('journal.reference') }}</label>
                <input id="entry-reference" v-model="reference" maxlength="255" class="rounded border border-slate-300 px-2 py-1">

                <label for="entry-description">{{ t('journal.description') }}</label>
                <input
                    id="entry-description"
                    v-model="description"
                    required
                    maxlength="1000"
                    class="col-span-3 rounded border border-slate-300 px-2 py-1"
                    :aria-invalid="(attempted && description.trim() === '') || undefined"
                >
            </div>

            <EntryGrid v-model="lines" :currency="currency" :accounts="accounts.postingOptions" :show-issues="attempted" :disabled="saving" />

            <div class="flex items-center justify-between gap-3">
                <p class="text-slate-600" aria-live="polite">{{ blockedReason ?? '' }}</p>
                <div class="flex gap-2">
                    <RouterLink
                        :to="id === null ? { name: 'journal' } : { name: 'journal-entry', params: { id } }"
                        class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100"
                    >
                        {{ t('common.cancel') }}
                    </RouterLink>
                    <button
                        type="submit"
                        class="rounded border border-blue-700 px-3 py-1 font-medium text-blue-800 hover:bg-blue-50 disabled:opacity-50"
                        :disabled="saving || blockedReason !== null"
                        :title="t('journal.editor.save_hint')"
                    >
                        {{ saving ? t('common.saving') : t('journal.editor.save_draft') }}
                    </button>
                    <button
                        type="button"
                        class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800 disabled:opacity-50"
                        :disabled="saving || blockedReason !== null"
                        @click="onSaveAndPost"
                    >
                        {{ t('journal.editor.save_and_post') }}
                    </button>
                </div>
            </div>
        </form>
        <div v-else class="h-64 animate-pulse rounded border border-slate-200 bg-white" aria-hidden="true" />

        <ConfirmDialog
            :open="confirmPost"
            :title="t('journal.confirm.post_title')"
            :message="t('journal.confirm.post_message', { date: entryDate })"
            :confirm-label="t('journal.actions.post')"
            :busy="saving"
            @confirm="post"
            @cancel="confirmPost = false"
        />
    </section>
</template>
