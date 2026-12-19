import { describe, expect, it } from 'vitest';
import { canSave, emptyLine, isBlank, lineIssues, toPayloadLines, totals, withAmount, type GridLine } from './grid';

/*
 * SRS §9: Vitest coverage of the balance calculation in the journal grid.
 */

function line(accountId: number | null, debit = '', credit = '', memo = ''): GridLine {
    return { ...emptyLine(), accountId, debit, credit, memo };
}

describe('totals', () => {
    it('sums both sides exactly and reports the difference', () => {
        const sums = totals([line(1, '100.10'), line(2, '0.20'), line(3, '', '100.30')], 'USD');

        expect(sums).toEqual({ debit: 10030n, credit: 10030n, difference: 0n });
    });

    it('does not drift the way floating point would', () => {
        // 0.1 + 0.2 !== 0.3 in floating point; in minor units it is exact.
        const sums = totals([line(1, '0.10'), line(2, '0.20'), line(3, '', '0.30')], 'USD');

        expect(sums.difference).toBe(0n);
    });

    it('ignores unparseable cells instead of guessing', () => {
        expect(totals([line(1, 'abc'), line(2, '', '5')], 'USD')).toEqual({ debit: 0n, credit: 500n, difference: -500n });
    });

    it('stays exact for totals beyond 2^53', () => {
        // Ten lines a side at the largest amount a line may carry.
        const max = '9999999999999.99';
        const rows = Array.from({ length: 10 }, (_, i) => [line(i + 1, max), line(i + 11, '', max)]).flat();
        const sums = totals([...rows, line(99, '0.01')], 'USD');

        expect(sums.debit).toBe(9_999_999_999_999_991n);
        expect(sums.debit > BigInt(Number.MAX_SAFE_INTEGER)).toBe(true);
        expect(sums.difference).toBe(1n);
    });
});

describe('withAmount', () => {
    it('clears the other side when one side is typed', () => {
        expect(withAmount(line(1, '', '50'), 'debit', '20')).toMatchObject({ debit: '20', credit: '' });
        expect(withAmount(line(1, '20'), 'credit', '5')).toMatchObject({ debit: '', credit: '5' });
    });

    it('leaves the other side alone when a cell is emptied', () => {
        expect(withAmount(line(1, '20', ''), 'credit', '')).toMatchObject({ debit: '20', credit: '' });
    });
});

describe('lineIssues', () => {
    it('ignores a blank row', () => {
        expect(isBlank(emptyLine())).toBe(true);
        expect(lineIssues(emptyLine(), 'USD')).toEqual([]);
    });

    it.each<[string, GridLine, string[]]>([
        ['no account', line(null, '10'), ['account']],
        ['no amount', line(1, '', '', 'memo only'), ['amount']],
        ['zero amount', line(1, '0'), ['amount']],
        ['both sides', line(1, '10', '10'), ['both_sides']],
        ['bad debit', line(1, '1.234'), ['invalid_debit']],
        ['bad credit', line(1, '', '-4'), ['invalid_credit']],
        ['complete', line(1, '10'), []],
    ])('%s', (_label, row, issues) => {
        expect(lineIssues(row, 'USD')).toEqual(issues);
    });
});

describe('canSave', () => {
    it('accepts a balanced entry of two or more lines, skipping blank rows', () => {
        expect(canSave([line(1, '10'), emptyLine(), line(2, '', '10')], 'USD')).toBe(true);
    });

    it.each<[string, GridLine[]]>([
        ['unbalanced', [line(1, '10'), line(2, '', '9.99')]],
        ['one line', [line(1, '10'), emptyLine()]],
        ['all zero', [line(1, '0'), line(2, '', '0')]],
        ['an incomplete line', [line(1, '10'), line(2, '', '10'), line(null, '', '', 'stray memo')]],
        ['an invalid amount', [line(1, '10'), line(2, '', '10.001')]],
    ])('refuses %s', (_label, rows) => {
        expect(canSave(rows, 'USD')).toBe(false);
    });
});

describe('toPayloadLines', () => {
    it('sends integer minor units, one side per line, blanks dropped', () => {
        expect(toPayloadLines([line(7, '1,234.5', '', ' rent '), emptyLine(), line(9, '', '1234.50')], 'USD')).toEqual([
            { account_id: 7, debit: 123450, memo: 'rent' },
            { account_id: 9, credit: 123450, memo: null },
        ]);
    });

    it('uses the currency exponent', () => {
        expect(toPayloadLines([line(1, '1500'), line(2, '', '1500')], 'JPY')).toEqual([
            { account_id: 1, debit: 1500, memo: null },
            { account_id: 2, credit: 1500, memo: null },
        ]);
    });
});
