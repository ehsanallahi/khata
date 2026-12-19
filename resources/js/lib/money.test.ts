import { describe, expect, it } from 'vitest';
import { formatMoney, parseAmount, toInput } from './money';

describe('formatMoney', () => {
    it.each([
        [123450, 'USD', '$1,234.50'],
        [0, 'USD', '$0.00'],
        [-50, 'USD', '-$0.50'],
        [-123456789, 'USD', '-$1,234,567.89'],
        [1500, 'JPY', '¥1,500'],
        [1234, 'KWD', 'KWD 1.234'],
        [100, 'PKR', 'PKR 1.00'],
    ])('formats %s %s as %s', (amount, currency, expected) => {
        // Intl uses a no-break space between code and digits.
        expect(formatMoney(amount, currency).replace(/\u00a0/g, ' ')).toBe(expected);
    });

    it('stays exact far beyond 2^53', () => {
        expect(formatMoney(9_007_199_254_740_993n, 'USD')).toBe('$90,071,992,547,409.93');
    });
});

describe('parseAmount', () => {
    it.each([
        ['1234.5', 123450n],
        ['1,234.50', 123450n],
        ['  42 ', 4200n],
        ['.75', 75n],
        ['10.', 1000n],
        ['0', 0n],
    ])('reads %j as %s minor units', (input, minor) => {
        expect(parseAmount(input, 'USD')).toEqual({ kind: 'amount', minor });
    });

    it.each(['-5', '1.234', '1,23', '12a', '1.2.3', '.', '1e3', '9999999999999999'])('refuses %j', (input) => {
        expect(parseAmount(input, 'USD')).toEqual({ kind: 'invalid' });
    });

    it('treats blank as empty', () => {
        expect(parseAmount('   ', 'USD')).toEqual({ kind: 'empty' });
    });

    it('follows the currency exponent', () => {
        expect(parseAmount('1500', 'JPY')).toEqual({ kind: 'amount', minor: 1500n });
        expect(parseAmount('15.5', 'JPY')).toEqual({ kind: 'invalid' });
        expect(parseAmount('1.234', 'KWD')).toEqual({ kind: 'amount', minor: 1234n });
    });
});

describe('toInput', () => {
    it.each([
        [123450, 'USD', '1234.50'],
        [5, 'USD', '0.05'],
        [-5, 'USD', '-0.05'],
        [1500, 'JPY', '1500'],
    ])('turns %s %s into %j', (amount, currency, expected) => {
        expect(toInput(amount, currency)).toBe(expected);
    });

    it('round-trips through parseAmount', () => {
        expect(parseAmount(toInput(987654321, 'USD'), 'USD')).toEqual({ kind: 'amount', minor: 987654321n });
    });
});
