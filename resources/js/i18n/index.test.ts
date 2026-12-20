import { describe, expect, it } from 'vitest';
import { t } from './index';

describe('t', () => {
    it('does not let a short placeholder eat the start of a longer one', () => {
        expect(t('common.showing', { from: 1, to: 25, total: 412 })).toBe('1–25 of 412');
        expect(t('common.page_of', { page: 2, pages: 17 })).toBe('Page 2 of 17');
    });

    it('leaves a placeholder with no value in place', () => {
        expect(t('common.page_of', { page: 2 })).toBe('Page 2 of :pages');
    });
});
