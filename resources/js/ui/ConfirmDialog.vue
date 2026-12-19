<script setup lang="ts">
import { nextTick, ref, useId, watch } from 'vue';
import { t } from '@/i18n';

/**
 * SRS §8: every destructive or irreversible action confirms with a dialog
 * naming what will happen. A native <dialog> opened modally: the browser
 * traps focus, Escape cancels, and focus returns to the opener on close.
 */
const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        message: string;
        confirmLabel: string;
        danger?: boolean;
        busy?: boolean;
        error?: string | null;
    }>(),
    { danger: false, busy: false, error: null },
);

const emit = defineEmits<{ confirm: []; cancel: [] }>();

const id = useId();
const dialog = ref<HTMLDialogElement | null>(null);
const cancelButton = ref<HTMLButtonElement | null>(null);

watch(
    () => props.open,
    async (open) => {
        const element = dialog.value;
        if (element === null) {
            return;
        }
        if (open && !element.open) {
            element.showModal();
            // Start on Cancel: Enter must not confirm an irreversible action by accident.
            await nextTick();
            cancelButton.value?.focus();
        } else if (!open && element.open) {
            element.close();
        }
    },
    { flush: 'post' },
);

function onCancel(event: Event): void {
    event.preventDefault();
    if (!props.busy) {
        emit('cancel');
    }
}
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-full max-w-md rounded border border-slate-300 p-0 shadow-xl backdrop:bg-slate-900/40"
        :aria-labelledby="`${id}-title`"
        :aria-describedby="`${id}-message`"
        @cancel="onCancel"
    >
        <form method="dialog" class="space-y-3 p-4" @submit.prevent="emit('confirm')">
            <h2 :id="`${id}-title`" class="text-base font-semibold">{{ title }}</h2>
            <p :id="`${id}-message`" class="text-slate-700">{{ message }}</p>
            <slot />
            <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-2 py-1 text-red-800">{{ error }}</p>
            <div class="flex justify-end gap-2 pt-1">
                <button
                    ref="cancelButton"
                    type="button"
                    class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100"
                    :disabled="busy"
                    @click="emit('cancel')"
                >
                    {{ t('common.cancel') }}
                </button>
                <button
                    type="submit"
                    class="rounded px-3 py-1 font-medium text-white disabled:opacity-60"
                    :class="danger ? 'bg-red-700 hover:bg-red-800' : 'bg-blue-700 hover:bg-blue-800'"
                    :disabled="busy"
                >
                    {{ busy ? t('common.working') : confirmLabel }}
                </button>
            </div>
        </form>
    </dialog>
</template>
