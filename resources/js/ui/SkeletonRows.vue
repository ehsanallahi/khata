<script setup lang="ts">
/**
 * SRS §8: loading states are skeletons of the eventual layout, not spinners.
 * Drop into a <tbody> while a table's rows load.
 */
withDefaults(defineProps<{ rows?: number; columns: number }>(), { rows: 8 });
</script>

<template>
    <tr v-for="row in rows" :key="row" aria-hidden="true">
        <td v-for="column in columns" :key="column" class="px-2 py-1.5">
            <div class="h-3 animate-pulse rounded bg-slate-200" :style="{ width: `${50 + ((row * 7 + column * 13) % 45)}%` }" />
        </td>
    </tr>
</template>
