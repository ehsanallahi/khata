<script setup lang="ts">
import { t } from '@/i18n';
import { formatDate } from '@/lib/dates';
import MoneyText from '@/ui/MoneyText.vue';
import SkeletonRows from '@/ui/SkeletonRows.vue';
import type { Payment } from './types';

/** Payments with what is still unapplied (held as the party's credit, FR-5.2). */
withDefaults(defineProps<{ payments: Payment[]; loading?: boolean; showParty?: boolean }>(), { loading: false, showParty: true });
</script>

<template>
    <table class="w-full border-collapse bg-white" :aria-busy="loading">
        <caption class="sr-only">{{ t('payments.title') }}</caption>
        <thead class="border-b border-slate-300 text-left text-slate-600">
            <tr>
                <th scope="col" class="w-32 px-2 py-1.5 font-medium">{{ t('payments.number') }}</th>
                <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('payments.date') }}</th>
                <th v-if="showParty" scope="col" class="px-2 py-1.5 font-medium">{{ t('payments.party') }}</th>
                <th scope="col" class="w-28 px-2 py-1.5 font-medium">{{ t('payments.direction') }}</th>
                <th scope="col" class="px-2 py-1.5 font-medium">{{ t('payments.bank_account') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('payments.amount') }}</th>
                <th scope="col" class="w-36 px-2 py-1.5 text-right font-medium">{{ t('payments.unapplied') }}</th>
            </tr>
        </thead>
        <tbody>
            <SkeletonRows v-if="loading && payments.length === 0" :columns="showParty ? 7 : 6" />
            <tr v-for="payment in payments" :key="payment.id" class="border-b border-slate-100 hover:bg-slate-50" :class="payment.status === 'reversed' ? 'text-slate-400' : ''">
                <td class="px-2 py-1 font-mono">
                    <RouterLink :to="{ name: 'payment', params: { id: payment.id } }" class="text-blue-800 hover:underline" :class="payment.status === 'reversed' ? 'line-through' : ''">
                        {{ payment.number }}
                    </RouterLink>
                </td>
                <td class="px-2 py-1 whitespace-nowrap">{{ formatDate(payment.payment_date) }}</td>
                <td v-if="showParty" class="px-2 py-1">
                    <RouterLink
                        v-if="payment.party"
                        :to="{ name: payment.party.type === 'customers' ? 'customer' : 'vendor', params: { id: payment.party.id } }"
                        class="hover:underline"
                    >
                        {{ payment.party.name }}
                    </RouterLink>
                </td>
                <td class="px-2 py-1">
                    {{ t(`payments.directions.${payment.direction}`) }}
                    <span v-if="payment.status === 'reversed'" class="text-xs">({{ t('payments.status.reversed') }})</span>
                </td>
                <td class="px-2 py-1 text-slate-600">{{ payment.bank_account?.name }}</td>
                <td class="px-2 py-1 text-right"><MoneyText :value="payment.amount" /></td>
                <td class="px-2 py-1 text-right"><MoneyText :value="payment.unallocated" blank-zero /></td>
            </tr>
            <tr v-if="!loading && payments.length === 0">
                <td :colspan="showParty ? 7 : 6" class="px-2 py-4 text-center text-slate-500">{{ t('payments.empty') }}</td>
            </tr>
        </tbody>
    </table>
</template>
