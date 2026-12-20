import { describe, expect, it } from 'vitest';
import { createRequestKeys } from './requestKeys';

describe('createRequestKeys', () => {
    it('reuses the key for a retry of the same request', () => {
        const { keyFor } = createRequestKeys();

        expect(keyFor(['match', { journal_line_ids: [1] }])).toBe(keyFor(['match', { journal_line_ids: [1] }]));
    });

    it('gives a different request its own key', () => {
        const { keyFor } = createRequestKeys();

        expect(keyFor(['match', { journal_line_ids: [1] }])).not.toBe(keyFor(['match', { journal_line_ids: [2] }]));
        expect(keyFor(['match', { journal_line_ids: [1] }])).not.toBe(keyFor(['entry', { account_id: 5 }]));
    });

    it('starts afresh after a reset', () => {
        const keys = createRequestKeys();
        const before = keys.keyFor('same');

        keys.reset();

        expect(keys.keyFor('same')).not.toBe(before);
    });
});
