<script setup lang="ts">
import { nextTick, ref, useId, watch } from 'vue';
import { t } from '@/i18n';

/**
 * A modal form: native <dialog> (focus trap, Escape cancels), a title, the
 * caller's fields in the slot, an error line, Cancel and Save. Focus starts
 * on the first field. The caller owns the data and the save.
 */
const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        saving?: boolean;
        error?: string | null;
        submitLabel?: string;
        width?: 'md' | 'lg' | 'xl';
    }>(),
    { saving: false, error: null, submitLabel: undefined, width: 'lg' },
);

const emit = defineEmits<{ submit: []; cancel: [] }>();

const id = useId();
const dialog = ref<HTMLDialogElement | null>(null);
const form = ref<HTMLFormElement | null>(null);

watch(
    () => props.open,
    async (open) => {
        const element = dialog.value;
        if (element === null) {
            return;
        }
        if (open && !element.open) {
            element.showModal();
            await nextTick();
            form.value?.querySelector<HTMLElement>('input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea')?.focus();
        } else if (!open && element.open) {
            element.close();
        }
    },
    { flush: 'post' },
);

function onCancel(event: Event): void {
    event.preventDefault();
    if (!props.saving) {
        emit('cancel');
    }
}

const widths = { md: 'max-w-md', lg: 'max-w-lg', xl: 'max-w-2xl' };
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-full rounded border border-slate-300 p-0 shadow-xl backdrop:bg-slate-900/40"
        :class="widths[width]"
        :aria-labelledby="`${id}-title`"
        @cancel="onCancel"
    >
        <form ref="form" class="space-y-3 p-4" novalidate @submit.prevent="emit('submit')">
            <h2 :id="`${id}-title`" class="text-base font-semibold">{{ title }}</h2>
            <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-2 py-1 text-red-800">{{ error }}</p>
            <slot />
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100" :disabled="saving" @click="emit('cancel')">
                    {{ t('common.cancel') }}
                </button>
                <button type="submit" class="rounded bg-blue-700 px-3 py-1 font-medium text-white hover:bg-blue-800 disabled:opacity-60" :disabled="saving">
                    {{ saving ? t('common.saving') : (submitLabel ?? t('common.save')) }}
                </button>
            </div>
        </form>
    </dialog>
</template>
