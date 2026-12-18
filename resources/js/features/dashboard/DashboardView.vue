<script setup lang="ts">
import { useSessionStore } from '@/features/auth/store';
import { t } from '@/i18n';

const session = useSessionStore();
</script>

<template>
    <section v-if="session.activeTenant !== null" class="space-y-3">
        <h1 class="text-lg font-semibold">{{ session.activeTenant.name }} — {{ t('dashboard.title') }}</h1>
        <dl class="grid max-w-md grid-cols-[auto_1fr] gap-x-6 gap-y-1">
            <dt class="text-slate-600">{{ t('dashboard.base_currency') }}</dt>
            <dd class="font-mono">{{ session.activeTenant.base_currency }}</dd>
            <dt class="text-slate-600">{{ t('dashboard.timezone') }}</dt>
            <dd>{{ session.activeTenant.timezone }}</dd>
            <dt class="text-slate-600">{{ t('dashboard.role') }}</dt>
            <dd>{{ t(`role.${session.activeTenant.role}`) }}</dd>
        </dl>
    </section>
</template>
