<script setup lang="ts">
import { computed } from 'vue';
import { t } from '@/i18n';
import { formatMoney } from '@/lib/money';
import type { Calculation } from './calculator';
import type { TaxOption } from './types';

/**
 * The live totals beside a document's lines: subtotal, discount, tax per
 * rate and total, recalculated on every keystroke by the same arithmetic the
 * server posts with. When editable, the discount is typed here.
 */
const props = withDefaults(
    defineProps<{
        calculation: Calculation;
        currency: string;
        taxRates: TaxOption[];
        discount?: string;
        discountEditable?: boolean;
        discountUnparsable?: boolean;
        disabled?: boolean;
    }>(),
    { discount: '', discountEditable: false, discountUnparsable: false, disabled: false },
);

const emit = defineEmits<{ 'update:discount': [value: string] }>();

const names = computed(() => new Map(props.taxRates.map((rate) => [rate.id, rate.name])));
const money = (amount: bigint): string => formatMoney(amount, props.currency);
const discountError = computed(() =>
    props.discountUnparsable ? t('documents.totals.discount_invalid') : props.calculation.discountInvalid ? t('errors.code.invalid_discount') : null,
);
</script>

<template>
    <dl class="grid grid-cols-[1fr_auto] gap-x-6 gap-y-1 rounded border border-slate-300 bg-white p-3 tabular" aria-live="polite">
        <dt class="text-slate-600">{{ t('documents.totals.subtotal') }}</dt>
        <dd class="text-right">{{ money(calculation.subtotal) }}</dd>

        <template v-if="discountEditable">
            <dt><label for="document-discount" class="text-slate-600">{{ t('documents.totals.discount') }}</label></dt>
            <dd class="text-right">
                <input
                    id="document-discount"
                    :value="discount"
                    inputmode="decimal"
                    class="w-32 rounded border border-slate-300 px-2 py-0.5 text-right tabular"
                    :class="discountError !== null ? 'border-red-500 bg-red-50' : ''"
                    :aria-invalid="discountError !== null || undefined"
                    aria-describedby="document-discount-error"
                    :disabled="disabled"
                    @input="emit('update:discount', ($event.target as HTMLInputElement).value)"
                >
            </dd>
            <dd v-if="discountError !== null" id="document-discount-error" class="col-span-2 text-right text-red-700">{{ discountError }}</dd>
        </template>
        <template v-else-if="calculation.discount > 0n">
            <dt class="text-slate-600">{{ t('documents.totals.discount') }}</dt>
            <dd class="text-right">−{{ money(calculation.discount) }}</dd>
        </template>

        <template v-for="group in calculation.taxGroups" :key="group.taxRateId">
            <dt class="text-slate-600">
                {{ t('documents.totals.tax_line', { name: names.get(group.taxRateId) ?? t('documents.lines.tax'), rate: group.rate }) }}
                <span class="text-xs text-slate-500">{{ t('documents.totals.on', { amount: money(group.taxable) }) }}</span>
            </dt>
            <dd class="text-right">{{ money(group.tax) }}</dd>
        </template>
        <template v-if="calculation.taxGroups.length === 0">
            <dt class="text-slate-600">{{ t('documents.totals.tax') }}</dt>
            <dd class="text-right">{{ money(0n) }}</dd>
        </template>

        <dt class="border-t border-slate-800 pt-1 font-semibold">{{ t('documents.totals.total') }}</dt>
        <dd class="border-t border-slate-800 pt-1 text-right font-semibold">{{ money(calculation.total) }}</dd>
        <slot />
    </dl>
</template>
