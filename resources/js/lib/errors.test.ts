import { describe, expect, it } from 'vitest';
import { t } from '@/i18n';
import { ApiError } from './api';
import { errorMessage, fieldError } from './errors';

describe('errorMessage', () => {
    it('maps a known domain-rule code to its message, ignoring the API prose', () => {
        const error = new ApiError(403, 'server wording that may change', 'not_a_tenant_member');

        expect(errorMessage(error)).toBe(t('errors.code.not_a_tenant_member'));
    });

    it('falls back to the HTTP status for an unknown code', () => {
        expect(errorMessage(new ApiError(422, 'x', 'some_future_code'))).toBe(t('errors.validation'));
    });

    it.each([
        [401, 'errors.unauthenticated'],
        [403, 'errors.forbidden'],
        [404, 'errors.not_found'],
        [419, 'errors.session_expired'],
        [429, 'errors.rate_limited'],
        [500, 'errors.server'],
        [503, 'errors.server'],
    ] as const)('maps status %i', (status, key) => {
        expect(errorMessage(new ApiError(status, 'x'))).toBe(t(key));
    });

    it('reports a network failure', () => {
        expect(errorMessage(new TypeError('Failed to fetch'))).toBe(t('errors.network'));
    });

    it('has a generic fallback for anything else', () => {
        expect(errorMessage(new Error('boom'))).toBe(t('errors.generic'));
        expect(errorMessage('a string')).toBe(t('errors.generic'));
    });
});

describe('fieldError', () => {
    it('returns the first message for a field', () => {
        const error = new ApiError(422, 'x', null, { email: ['first', 'second'] });

        expect(fieldError(error, 'email')).toBe('first');
        expect(fieldError(error, 'password')).toBeNull();
        expect(fieldError(new Error('x'), 'email')).toBeNull();
    });
});
