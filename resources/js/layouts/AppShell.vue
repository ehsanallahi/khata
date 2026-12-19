<script setup lang="ts">
import { useRouter } from 'vue-router';
import TenantSwitcher from '@/features/auth/TenantSwitcher.vue';
import { useSessionStore } from '@/features/auth/store';
import { t, type MessageKey } from '@/i18n';

/**
 * Persistent left navigation, tenant switcher in the header, content area
 * (SRS §8 Structure). Feature areas add their nav entries as they land.
 */
const session = useSessionStore();
const router = useRouter();

const navigation: { to: string; label: MessageKey; exact?: boolean }[] = [
    { to: '/', label: 'nav.dashboard', exact: true },
    { to: '/journal', label: 'nav.journal' },
    { to: '/accounts', label: 'nav.accounts' },
    { to: '/reports/trial-balance', label: 'nav.trial_balance' },
    { to: '/settings/periods', label: 'nav.periods' },
];

async function logout(): Promise<void> {
    await session.logout();
    await router.replace({ name: 'login' });
}
</script>

<template>
    <div class="flex h-screen flex-col bg-slate-50 text-slate-900">
        <header class="flex h-11 shrink-0 items-center justify-between gap-4 bg-slate-900 px-4 text-white">
            <span class="font-semibold">{{ t('app.name') }}</span>
            <div class="flex items-center gap-4">
                <TenantSwitcher />
                <span class="text-slate-300">{{ session.user?.name }}</span>
                <button type="button" class="rounded px-2 py-1 hover:bg-slate-700" @click="logout">
                    {{ t('auth.logout') }}
                </button>
            </div>
        </header>

        <div class="flex min-h-0 flex-1">
            <nav :aria-label="t('shell.navigation')" class="w-48 shrink-0 border-r border-slate-300 bg-white py-2">
                <RouterLink
                    v-for="item in navigation"
                    :key="item.to"
                    :to="item.to"
                    class="block px-4 py-1.5 hover:bg-slate-100"
                    :active-class="item.exact ? '' : 'bg-blue-50 font-medium text-blue-800'"
                    :exact-active-class="item.exact ? 'bg-blue-50 font-medium text-blue-800' : ''"
                >
                    {{ t(item.label) }}
                </RouterLink>
            </nav>

            <main class="min-w-0 flex-1 overflow-auto p-4">
                <p v-if="session.activeTenant === null" role="status" class="rounded border border-amber-300 bg-amber-50 px-3 py-2">
                    {{ t('shell.no_tenant') }}
                </p>
                <RouterView v-else />
            </main>
        </div>
    </div>
</template>
