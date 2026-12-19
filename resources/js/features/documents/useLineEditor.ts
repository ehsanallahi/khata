import { computed, ref, type Ref } from 'vue';
import { parseAmount } from '@/lib/money';
import { blankLine, calculateLines, linesComplete, parseDiscount, toPayloadLines, type EditorLine } from './lines';
import type { LinePayload, PreviewLine, TaxOption } from './types';

/**
 * The lines, discount and live totals of a document being edited. The
 * calculation runs through the same arithmetic as the server
 * (calculator.ts), so what the totals panel and preview show is what
 * issuing will post.
 */
export function useLineEditor(currency: Ref<string>, taxRates: Ref<TaxOption[]>, withDiscount = true) {
    const lines = ref<EditorLine[]>([blankLine()]);
    const discount = ref('');

    const discountMinor = computed(() => (withDiscount ? parseDiscount(discount.value, currency.value) : 0n));
    const calculation = computed(() => calculateLines(lines.value, currency.value, taxRates.value, discountMinor.value ?? 0n));
    const complete = computed(() => linesComplete(lines.value, currency.value));

    /** Why the document cannot be saved yet, as a message key, or null. */
    const blocker = computed<'lines' | 'discount' | 'total' | null>(() => {
        if (!complete.value) {
            return 'lines';
        }
        if (discountMinor.value === null || calculation.value.discountInvalid) {
            return 'discount';
        }
        if (calculation.value.total <= 0n) {
            return 'total';
        }

        return null;
    });

    const rates = computed(() => new Map(taxRates.value.map((rate) => [rate.id, rate.rate])));

    const previewLines = computed<PreviewLine[]>(() =>
        lines.value.map((line, index) => {
            const price = parseAmount(line.unitPrice, currency.value);

            return {
                description: line.description,
                quantity: line.quantity,
                unitPrice: price.kind === 'amount' ? price.minor : 0n,
                taxRate: line.taxRateId === null ? null : (rates.value.get(line.taxRateId) ?? null),
                lineTotal: calculation.value.lines[index]?.lineTotal ?? 0n,
            };
        }),
    );

    /** Lines without their row keys, for dirty tracking. */
    const snapshot = computed(() => ({
        discount: discount.value,
        lines: lines.value.map(({ description, accountId, quantity, unitPrice, taxRateId }) => ({ description, accountId, quantity, unitPrice, taxRateId })),
    }));

    function payloadLines(): LinePayload[] {
        return toPayloadLines(lines.value, currency.value);
    }

    return { lines, discount, discountMinor, calculation, complete, blocker, previewLines, snapshot, payloadLines };
}
