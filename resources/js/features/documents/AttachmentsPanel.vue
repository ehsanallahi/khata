<script setup lang="ts">
import { computed, ref } from 'vue';
import { t } from '@/i18n';
import { api, newIdempotencyKey } from '@/lib/api';
import { errorMessage, fieldError } from '@/lib/errors';
import ConfirmDialog from '@/ui/ConfirmDialog.vue';
import type { Attachment } from './types';

/**
 * Receipts on a bill or expense (FR-4.3): images and PDFs up to 10 MB,
 * images shown as inline thumbnails. Links are signed and expire, so the
 * parent re-fetches the document after every change.
 */
const props = defineProps<{ attachments: Attachment[]; uploadPath: string; canWrite: boolean }>();
const emit = defineEmits<{ changed: [] }>();

const ACCEPT = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
const MAX_BYTES = 10 * 1024 * 1024;

const input = ref<HTMLInputElement | null>(null);
const dragging = ref(false);
const uploading = ref(false);
const error = ref<string | null>(null);
const removing = ref<Attachment | null>(null);
const busy = ref(false);
const removeError = ref<string | null>(null);

const accept = ACCEPT.join(',');

function size(bytes: number): string {
    return bytes < 1024 * 1024 ? t('documents.attachments.kb', { size: Math.max(1, Math.round(bytes / 1024)) }) : t('documents.attachments.mb', { size: (bytes / 1024 / 1024).toFixed(1) });
}

async function upload(files: FileList | null): Promise<void> {
    const file = files?.[0];
    if (file === undefined) {
        return;
    }
    error.value = null;

    // The server checks the content; this only saves a round trip.
    if (!ACCEPT.includes(file.type)) {
        error.value = t('documents.attachments.wrong_type');
        return;
    }
    if (file.size > MAX_BYTES) {
        error.value = t('documents.attachments.too_large');
        return;
    }

    const form = new FormData();
    form.append('file', file);
    uploading.value = true;
    try {
        await api.upload(props.uploadPath, form, { idempotencyKey: newIdempotencyKey() });
        emit('changed');
    } catch (caught) {
        error.value = fieldError(caught, 'file') ?? errorMessage(caught);
    } finally {
        uploading.value = false;
        if (input.value !== null) {
            input.value.value = '';
        }
    }
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    if (props.canWrite && !uploading.value) {
        void upload(event.dataTransfer?.files ?? null);
    }
}

async function confirmRemove(): Promise<void> {
    const target = removing.value;
    if (target === null) {
        return;
    }
    busy.value = true;
    removeError.value = null;
    try {
        await api.delete(`/attachments/${target.id}`);
        removing.value = null;
        emit('changed');
    } catch (caught) {
        removeError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

const removeMessage = computed(() => t('documents.attachments.confirm_message', { name: removing.value?.original_name ?? '' }));
</script>

<template>
    <section class="space-y-2" :aria-label="t('documents.attachments.title')">
        <h2 class="font-semibold">{{ t('documents.attachments.title') }}</h2>

        <ul class="flex flex-wrap gap-3">
            <li v-for="attachment in attachments" :key="attachment.id" class="w-40 rounded border border-slate-300 bg-white p-1.5">
                <a :href="attachment.url" target="_blank" rel="noopener" class="block">
                    <img
                        v-if="attachment.is_image"
                        :src="attachment.url"
                        :alt="attachment.original_name"
                        class="h-28 w-full rounded-sm bg-slate-100 object-cover"
                        loading="lazy"
                    >
                    <span v-else class="flex h-28 items-center justify-center rounded-sm bg-red-50 font-semibold text-red-800" aria-hidden="true">PDF</span>
                    <span class="mt-1 block truncate text-blue-800 hover:underline" :title="attachment.original_name">{{ attachment.original_name }}</span>
                </a>
                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span>{{ size(attachment.size_bytes) }}</span>
                    <button
                        v-if="canWrite"
                        type="button"
                        class="text-red-700 hover:underline"
                        :aria-label="t('documents.attachments.remove', { name: attachment.original_name })"
                        @click="removing = attachment; removeError = null"
                    >
                        {{ t('documents.attachments.remove_short') }}
                    </button>
                </div>
            </li>
            <li v-if="attachments.length === 0 && !canWrite" class="text-slate-500">{{ t('documents.attachments.empty') }}</li>
        </ul>

        <div
            v-if="canWrite"
            class="rounded border-2 border-dashed px-3 py-3 text-center"
            :class="dragging ? 'border-blue-600 bg-blue-50' : 'border-slate-300 bg-white'"
            @dragover.prevent="dragging = true"
            @dragleave="dragging = false"
            @drop.prevent="onDrop"
        >
            <label class="cursor-pointer text-blue-800 hover:underline">
                <input ref="input" type="file" class="sr-only" :accept="accept" :disabled="uploading" @change="upload(($event.target as HTMLInputElement).files)">
                {{ uploading ? t('documents.attachments.uploading') : t('documents.attachments.choose') }}
            </label>
            <span class="text-slate-500"> {{ t('documents.attachments.or_drop') }}</span>
            <p class="text-xs text-slate-500">{{ t('documents.attachments.limits') }}</p>
        </div>
        <p v-if="error !== null" role="alert" class="text-red-700">{{ error }}</p>

        <ConfirmDialog
            :open="removing !== null"
            :title="t('documents.attachments.confirm_title')"
            :message="removeMessage"
            :confirm-label="t('documents.attachments.remove_short')"
            danger
            :busy="busy"
            :error="removeError"
            @confirm="confirmRemove"
            @cancel="removing = null"
        />
    </section>
</template>
