<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { t } from '@/i18n';
import { errorMessage, fieldError } from '@/lib/errors';
import { useSessionStore } from './store';

/** Matches ChangePasswordRequest::MIN_LENGTH; the server has the last word. */
const MIN_LENGTH = 12;

const session = useSessionStore();

const form = reactive({ current: '', password: '', confirmation: '' });
const submitting = ref(false);
const error = ref<unknown>(null);
const done = ref(false);
const attempted = ref(false);

const tooShort = computed(() => form.password.length > 0 && form.password.length < MIN_LENGTH);
const mismatch = computed(() => form.confirmation.length > 0 && form.password !== form.confirmation);

const currentError = computed(() => fieldError(error.value, 'current_password'));
const passwordError = computed(() => {
    if (attempted.value && tooShort.value) {
        return t('account.password.too_short', { min: MIN_LENGTH });
    }

    return fieldError(error.value, 'password');
});
const confirmError = computed(() => (attempted.value && mismatch.value ? t('account.password.mismatch') : null));

/** A failure that isn't about one field, e.g. too many attempts. */
const generalError = computed(() =>
    error.value !== null && currentError.value === null && fieldError(error.value, 'password') === null ? errorMessage(error.value) : null,
);

async function submit(): Promise<void> {
    attempted.value = true;
    done.value = false;
    error.value = null;

    if (tooShort.value || mismatch.value || form.current === '' || form.password === '') {
        return;
    }

    submitting.value = true;
    try {
        await session.changePassword(form.current, form.password, form.confirmation);
        Object.assign(form, { current: '', password: '', confirmation: '' });
        attempted.value = false;
        done.value = true;
    } catch (caught) {
        error.value = caught;
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <section class="max-w-md space-y-4">
        <h1 class="text-lg font-semibold">{{ t('account.password.title') }}</h1>
        <p class="text-slate-600">{{ t('account.password.help') }}</p>

        <p v-if="done" role="status" class="rounded border border-green-300 bg-green-50 px-3 py-2 text-green-800">
            {{ t('account.password.done') }}
        </p>
        <p v-if="generalError !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">
            {{ generalError }}
        </p>

        <form class="space-y-4 rounded border border-slate-300 bg-white p-4" novalidate @submit.prevent="submit">
            <!-- Lets password managers tie the new password to this account. -->
            <input type="text" autocomplete="username" :value="session.user?.email ?? ''" hidden readonly>

            <div class="space-y-1">
                <label for="current-password" class="block font-medium text-slate-700">{{ t('account.password.current') }}</label>
                <input
                    id="current-password"
                    v-model="form.current"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="w-full rounded border border-slate-400 px-2 py-1.5"
                    :aria-invalid="currentError !== null"
                    :aria-describedby="currentError !== null ? 'current-password-error' : undefined"
                >
                <p v-if="currentError !== null" id="current-password-error" class="text-red-700">{{ currentError }}</p>
            </div>

            <div class="space-y-1">
                <label for="new-password" class="block font-medium text-slate-700">{{ t('account.password.new') }}</label>
                <input
                    id="new-password"
                    v-model="form.password"
                    type="password"
                    autocomplete="new-password"
                    required
                    :minlength="MIN_LENGTH"
                    class="w-full rounded border border-slate-400 px-2 py-1.5"
                    :aria-invalid="passwordError !== null"
                    aria-describedby="new-password-hint"
                >
                <p id="new-password-hint" class="text-slate-500">{{ t('account.password.new_hint', { min: MIN_LENGTH }) }}</p>
                <p v-if="passwordError !== null" class="text-red-700">{{ passwordError }}</p>
            </div>

            <div class="space-y-1">
                <label for="confirm-password" class="block font-medium text-slate-700">{{ t('account.password.confirm') }}</label>
                <input
                    id="confirm-password"
                    v-model="form.confirmation"
                    type="password"
                    autocomplete="new-password"
                    required
                    class="w-full rounded border border-slate-400 px-2 py-1.5"
                    :aria-invalid="confirmError !== null"
                >
                <p v-if="confirmError !== null" class="text-red-700">{{ confirmError }}</p>
            </div>

            <button
                type="submit"
                class="rounded bg-blue-700 px-3 py-1.5 font-medium text-white hover:bg-blue-800 disabled:opacity-60"
                :disabled="submitting"
            >
                {{ submitting ? t('account.password.submitting') : t('account.password.submit') }}
            </button>
        </form>
    </section>
</template>
