import { describe, expect, it } from 'vitest';
import { applyOldestFirst, checkAllocations, toAllocationPayload, type OpenDocument } from './allocation';

const documents: OpenDocument[] = [
    { id: 3, number: 'INV-00003', date: '2026-07-10', due: '2026-08-09', total: 300_00n, open: 300_00n },
    { id: 1, number: 'INV-00001', date: '2026-06-01', due: '2026-07-01', total: 100_00n, open: 40_00n },
    { id: 2, number: 'INV-00002', date: '2026-06-15', due: '2026-07-15', total: 200_00n, open: 200_00n },
];

describe('payment allocation', () => {
    it('applies a payment to the oldest due documents first', () => {
        expect([...applyOldestFirst(250_00n, documents)]).toEqual([
            [1, 40_00n],
            [2, 200_00n],
            [3, 10_00n],
        ]);
    });

    it('leaves a remainder when the payment is more than is open', () => {
        const applied = applyOldestFirst(1000_00n, documents);
        const total = [...applied.values()].reduce((sum, value) => sum + value, 0n);

        expect(total).toBe(540_00n);
    });

    it('flags a row above the document\'s open amount, and over-application', () => {
        const rows = [
            { documentId: 1, amount: '40.01' },
            { documentId: 2, amount: '150' },
            { documentId: 3, amount: '' },
        ];

        const check = checkAllocations(100_00n, rows, documents, 'USD');

        expect([...check.invalidRows]).toEqual([1]);
        expect(check.applied).toBe(150_00n);
        expect(check.overApplied).toBe(true);
        expect(check.remainder).toBe(-50_00n);
    });

    it('sends only non-zero rows', () => {
        expect(
            toAllocationPayload(
                [
                    { documentId: 1, amount: '0' },
                    { documentId: 2, amount: '12.50' },
                    { documentId: 3, amount: '' },
                ],
                'USD',
            ),
        ).toEqual([{ document_id: 2, amount: 12_50 }]);
    });
});
