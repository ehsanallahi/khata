<script setup lang="ts">
import { t } from '@/i18n';
import { DEMO_LOGINS, isDemo } from './demo';

defineProps<{ disabled?: boolean }>();
const emit = defineEmits<{ pick: [email: string] }>();

const demo = isDemo();
</script>

<template>
    <section v-if="demo" aria-labelledby="demo-title" class="w-full max-w-sm space-y-2 rounded border border-blue-200 bg-blue-50 p-4">
        <h2 id="demo-title" class="font-semibold text-blue-900">{{ t('auth.demo.title') }}</h2>
        <p class="text-slate-700">{{ t('auth.demo.help') }}</p>
        <ul class="divide-y divide-blue-100">
            <li v-for="login in DEMO_LOGINS" :key="login.email" class="flex items-center justify-between gap-3 py-1.5">
                <div class="min-w-0">
                    <div class="truncate font-mono text-slate-900">{{ login.email }}</div>
                    <div class="text-xs text-slate-600">{{ t(login.label) }}</div>
                </div>
                <button
                    type="button"
                    class="shrink-0 rounded border border-blue-700 bg-white px-2.5 py-1 font-medium text-blue-800 hover:bg-blue-100 disabled:opacity-60"
                    :disabled="disabled"
                    :aria-label="`${t('auth.demo.sign_in_as')} ${login.email}`"
                    @click="emit('pick', login.email)"
                >
                    {{ t('auth.demo.sign_in_as') }}
                </button>
            </li>
        </ul>
    </section>
</template>
