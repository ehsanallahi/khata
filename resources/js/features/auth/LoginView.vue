<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from '@/i18n';
import { errorMessage, fieldError } from '@/lib/errors';
import DemoLogins from './DemoLogins.vue';
import { DEMO_PASSWORD } from './demo';
import { useSessionStore } from './store';

const session = useSessionStore();
const router = useRouter();
const route = useRoute();

const form = reactive({ email: '', password: '', remember: false });
const submitting = ref(false);
const error = ref<unknown>(null);

/** Only follow same-origin, path-only redirects. */
function redirectTarget(): string {
    const target = route.query.redirect;

    return typeof target === 'string' && target.startsWith('/') && !target.startsWith('//') ? target : '/';
}

async function submit(): Promise<void> {
    submitting.value = true;
    error.value = null;

    try {
        await session.login(form.email, form.password, form.remember);
        await router.replace(redirectTarget());
    } catch (caught) {
        error.value = caught;
    } finally {
        submitting.value = false;
    }
}

function signInAs(email: string): void {
    form.email = email;
    form.password = DEMO_PASSWORD;
    void submit();
}
</script>

<template>
    <main class="flex min-h-screen flex-col items-center justify-center gap-4 bg-slate-100 p-4">
        <form class="w-full max-w-sm space-y-4 rounded border border-slate-300 bg-white p-6" novalidate @submit.prevent="submit">
            <h1 class="text-lg font-semibold text-slate-900">{{ t('auth.title') }}</h1>

            <p v-if="error !== null" role="alert" class="rounded border border-red-300 bg-red-50 px-3 py-2 text-red-800">
                {{ fieldError(error, 'email') ?? errorMessage(error) }}
            </p>

            <div class="space-y-1">
                <label for="email" class="block font-medium text-slate-700">{{ t('auth.email') }}</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    required
                    autofocus
                    class="w-full rounded border border-slate-400 px-2 py-1.5"
                    :aria-invalid="fieldError(error, 'email') !== null"
                >
            </div>

            <div class="space-y-1">
                <label for="password" class="block font-medium text-slate-700">{{ t('auth.password') }}</label>
                <input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="w-full rounded border border-slate-400 px-2 py-1.5"
                    :aria-invalid="fieldError(error, 'password') !== null"
                >
                <p v-if="fieldError(error, 'password')" class="text-red-700">{{ fieldError(error, 'password') }}</p>
            </div>

            <label class="flex items-center gap-2 text-slate-700">
                <input v-model="form.remember" type="checkbox">
                {{ t('auth.remember') }}
            </label>

            <button
                type="submit"
                class="w-full rounded bg-blue-700 px-3 py-1.5 font-medium text-white hover:bg-blue-800 disabled:opacity-60"
                :disabled="submitting"
            >
                {{ submitting ? t('auth.submitting') : t('auth.submit') }}
            </button>
        </form>

        <DemoLogins :disabled="submitting" @pick="signInAs" />
    </main>
</template>
