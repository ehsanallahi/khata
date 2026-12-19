import { computed, onBeforeUnmount, onMounted, ref, watch, type ComputedRef, type Ref } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import { t } from '@/i18n';
import { newIdempotencyKey } from '@/lib/api';

/**
 * What every document editor shares (SRS §8 Behaviour):
 *  - dirty tracking against the last saved snapshot;
 *  - the unsaved-changes guard on route leave and tab close;
 *  - one Idempotency-Key per attempt, renewed when the form changes, so a
 *    retry after a network failure is not applied twice;
 *  - Ctrl+S to save.
 */
export interface DraftForm {
    dirty: ComputedRef<boolean>;
    saving: Ref<boolean>;
    /** Call after loading or saving: the form as it now stands is clean. */
    markSaved: () => void;
    /** The key for this save attempt. */
    saveKey: () => string;
    /** The key for this post attempt (issue, approve, record). */
    postKey: () => string;
    /** Call after a post succeeds. */
    renewPostKey: () => void;
    onKeydown: (event: KeyboardEvent) => void;
}

export function useDraftForm(snapshot: () => unknown, save: () => unknown): DraftForm {
    const serialised = computed(() => JSON.stringify(snapshot()));
    const saved = ref(serialised.value);
    const saving = ref(false);
    const dirty = computed(() => serialised.value !== saved.value);

    let saveKey = newIdempotencyKey();
    let postKey = newIdempotencyKey();

    // A changed form is a new action: it gets new keys.
    watch(serialised, () => {
        saveKey = newIdempotencyKey();
        postKey = newIdempotencyKey();
    });

    onBeforeRouteLeave(() => (dirty.value && !saving.value ? window.confirm(t('common.unsaved_confirm')) : true));

    function beforeUnload(event: BeforeUnloadEvent): void {
        if (dirty.value) {
            event.preventDefault();
        }
    }

    onMounted(() => window.addEventListener('beforeunload', beforeUnload));
    onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));

    return {
        dirty,
        saving,
        markSaved: () => {
            saved.value = serialised.value;
        },
        saveKey: () => saveKey,
        postKey: () => postKey,
        renewPostKey: () => {
            postKey = newIdempotencyKey();
        },
        onKeydown: (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                if (!saving.value) {
                    void save();
                }
            }
        },
    };
}
