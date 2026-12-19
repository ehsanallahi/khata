import { describe, expect, it } from 'vitest';
import { allocate, calculate, multiplyHalfUp, parseDecimal, type CalculatorLine } from './calculator';
import cases from './calculator.cases.json';

/*
 * The editor's live totals must be the totals the server posts. The fixture
 * was produced by App\Documents\Calculator, and tests/Unit/Documents/
 * CalculatorTest.php checks the PHP side still reproduces it.
 */

interface Case {
    currency: string;
    discount: number;
    lines: { quantity: string; unit_price: number; tax_rate_id: number | null; tax_rate: string | null }[];
    expected: { subtotal: number; discount: number; tax: number; total: number; lines: [number, number, number][] };
}

const line = (quantity: string, unitPrice: number, taxRateId: number | null = null, taxRate: string | null = null): CalculatorLine => ({
    quantity,
    unitPrice: BigInt(unitPrice),
    taxRateId,
    taxRate,
});

describe('document calculator', () => {
    it('matches the server on every fixture case', () => {
        for (const [index, item] of (cases as Case[]).entries()) {
            const result = calculate(
                item.lines.map((l) => line(l.quantity, l.unit_price, l.tax_rate_id, l.tax_rate)),
                BigInt(item.discount),
            );

            expect(
                {
                    subtotal: Number(result.subtotal),
                    discount: Number(result.discount),
                    tax: Number(result.tax),
                    total: Number(result.total),
                    lines: result.lines.map((l) => [Number(l.lineTotal), Number(l.discount), Number(l.tax)]),
                },
                `case ${index}`,
            ).toEqual(item.expected);
        }
    });

    it('works the phase 4 gate invoice: 4 × 250.00 at 17.5 % less 50.00', () => {
        const result = calculate([line('4', 250_00, 1, '17.5')], 50_00n);

        expect(result.subtotal).toBe(1000_00n);
        expect(result.tax).toBe(166_25n);
        expect(result.total).toBe(1116_25n);
        expect(result.taxGroups).toEqual([{ taxRateId: 1, rate: '17.5', taxable: 950_00n, tax: 166_25n }]);
    });

    it('rounds tax once per rate, not once per line', () => {
        // Three lines of 0.10 at 5 %: per line 0.005 would round to 0.01 each (0.03);
        // once on 0.30 it is 0.015 → 0.02.
        const result = calculate([line('1', 10, 7, '5'), line('1', 10, 7, '5'), line('1', 10, 7, '5')]);

        expect(result.tax).toBe(2n);
        expect(result.lines.map((l) => l.tax)).toEqual([1n, 1n, 0n]);
    });

    it('flags a discount above the subtotal and previews without it', () => {
        const result = calculate([line('1', 100)], 101n);

        expect(result.discountInvalid).toBe(true);
        expect(result.total).toBe(100n);
    });

    it('treats a quantity still being typed as zero', () => {
        expect(calculate([line('', 100), line('2.', 100)]).subtotal).toBe(0n);
    });

    it('splits exactly, largest remainder first', () => {
        expect(allocate(100n, [1n, 1n, 1n])).toEqual([34n, 33n, 33n]);
        expect(allocate(5n, [0n, 0n])).toEqual([0n, 0n]);
        expect(allocate(-10n, [1n, 2n])).toEqual([-3n, -7n]);
    });

    it('rounds half up', () => {
        expect(multiplyHalfUp(1n, { mantissa: 5n, scale: 1 })).toBe(1n);
        expect(multiplyHalfUp(1n, { mantissa: 4n, scale: 1 })).toBe(0n);
        expect(multiplyHalfUp(-1n, { mantissa: 5n, scale: 1 })).toBe(-1n);
        expect(parseDecimal('1.')).toBeNull();
        expect(parseDecimal('0012.50')).toEqual({ mantissa: 1250n, scale: 2 });
    });
});
