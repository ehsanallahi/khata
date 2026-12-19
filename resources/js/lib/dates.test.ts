import { describe, expect, it } from 'vitest';
import { addDays, todayIn } from './dates';

describe('dates', () => {
    it('adds days across month and year ends, with no timezone shift', () => {
        expect(addDays('2026-07-01', 30)).toBe('2026-07-31');
        expect(addDays('2026-12-15', 30)).toBe('2027-01-14');
        expect(addDays('2028-02-28', 1)).toBe('2028-02-29');
        expect(addDays('', 30)).toBe('');
    });

    it('reads today in the tenant timezone', () => {
        // 21:00 UTC on 31 Dec is already 1 Jan in Karachi (UTC+5).
        expect(todayIn('Asia/Karachi', new Date('2026-12-31T21:00:00Z'))).toBe('2027-01-01');
        expect(todayIn('UTC', new Date('2026-12-31T21:00:00Z'))).toBe('2026-12-31');
    });
});
