<script setup lang="ts">
import { ref } from 'vue';
import { t } from '@/i18n';
import { errorMessage } from '@/lib/errors';
import { useSessionStore } from './store';

const session = useSessionStore();
const switching = ref(false);
const error = ref<string | null>(null);

async function onChange(event: Event): Promise<void> {
    const tenantId = Number((event.target as HTMLSelectElement).value);
    switching.value = true;
    error.value = null;

    try {
        await session.switchTenant(tenantId);
        // A full reload guarantees no feature store still holds the previous
        // tenant's data. Cheap, and impossible to get subtly wrong.
        window.location.assign('/');
    } catch (caught) {
        error.value = errorMessage(caught);
        switching.value = false;
    }
}
</script>

<template>
    <div v-if="session.user !== null && session.user.tenants.length > 0" class="flex items-center gap-2">
        <label for="tenant-switcher" class="text-slate-300">{{ t('shell.tenant') }}</label>
        <select
            id="tenant-switcher"
            class="rounded border border-slate-600 bg-slate-800 px-2 py-1 text-white"
            :value="session.activeTenant?.id"
            :disabled="switching"
            @change="onChange"
        >
            <option v-for="tenant in session.user.tenants" :key="tenant.id" :value="tenant.id">
                {{ tenant.name }}
            </option>
        </select>
        <span v-if="error !== null" role="alert" class="text-red-300">{{ error }}</span>
    </div>
</template>
