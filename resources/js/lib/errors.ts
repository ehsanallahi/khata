import { hasMessage, t } from '@/i18n';
import { ApiError } from './api';

/**
 * Turn any thrown value into a message for the user (SRS §8 Behaviour).
 *
 * A domain-rule `code` from the API wins, then the HTTP status, then a
 * generic fallback. The API's prose message is never shown as-is: it is not
 * translated and may change.
 */
export function errorMessage(error: unknown): string {
    if (error instanceof ApiError) {
        if (error.code !== null) {
            const key = `errors.code.${error.code}`;
            if (hasMessage(key)) {
                return t(key);
            }
        }

        switch (error.status) {
            case 401:
                return t('errors.unauthenticated');
            case 403:
                return t('errors.forbidden');
            case 404:
                return t('errors.not_found');
            case 419:
                return t('errors.session_expired');
            case 422:
                return t('errors.validation');
            case 429:
                return t('errors.rate_limited');
        }

        if (error.status >= 500) {
            return t('errors.server');
        }
    }

    // fetch() rejects with a TypeError when the network request itself fails.
    if (error instanceof TypeError) {
        return t('errors.network');
    }

    return t('errors.generic');
}

/**
 * First validation message for a field, if any.
 */
export function fieldError(error: unknown, field: string): string | null {
    if (!(error instanceof ApiError)) {
        return null;
    }

    return error.fieldErrors[field]?.[0] ?? null;
}
