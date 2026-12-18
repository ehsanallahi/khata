/**
 * The one HTTP client for /api/v1 (SRS §7).
 *
 * Sanctum SPA cookie auth: the session cookie travels automatically; mutating
 * requests carry the XSRF-TOKEN cookie back as the X-XSRF-TOKEN header. No
 * token is ever stored in JavaScript.
 */

export type FieldErrors = Record<string, string[]>;

export class ApiError extends Error {
    constructor(
        public readonly status: number,
        message: string,
        /** Stable domain-rule code from the API, e.g. "period_closed". */
        public readonly code: string | null = null,
        public readonly fieldErrors: FieldErrors = {},
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

type Method = 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE';

const BASE = '/api/v1';
const XSRF_COOKIE = 'XSRF-TOKEN';

let csrfRequest: Promise<void> | null = null;

function readCookie(name: string): string | null {
    const prefix = `${name}=`;
    const match = document.cookie.split('; ').find((part) => part.startsWith(prefix));

    return match === undefined ? null : decodeURIComponent(match.slice(prefix.length));
}

async function refreshCsrfCookie(): Promise<void> {
    // Concurrent callers share one in-flight request.
    csrfRequest ??= fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
        .then(() => undefined)
        .finally(() => {
            csrfRequest = null;
        });

    await csrfRequest;
}

function toApiError(status: number, payload: unknown): ApiError {
    const body = (typeof payload === 'object' && payload !== null ? payload : {}) as {
        message?: unknown;
        code?: unknown;
        errors?: unknown;
    };

    return new ApiError(
        status,
        typeof body.message === 'string' ? body.message : `Request failed with status ${status}`,
        typeof body.code === 'string' ? body.code : null,
        typeof body.errors === 'object' && body.errors !== null ? (body.errors as FieldErrors) : {},
    );
}

async function send(method: Method, path: string, body: unknown): Promise<Response> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const token = readCookie(XSRF_COOKIE);
    if (token !== null) {
        headers['X-XSRF-TOKEN'] = token;
    }

    return fetch(`${BASE}${path}`, {
        method,
        headers,
        credentials: 'same-origin',
        body: body === undefined ? undefined : JSON.stringify(body),
    });
}

export async function request<T>(method: Method, path: string, body?: unknown): Promise<T> {
    if (method !== 'GET' && readCookie(XSRF_COOKIE) === null) {
        await refreshCsrfCookie();
    }

    let response = await send(method, path, body);

    // 419: the CSRF token expired with the session. Refresh it and retry once.
    if (response.status === 419) {
        await refreshCsrfCookie();
        response = await send(method, path, body);
    }

    if (response.status === 204) {
        return undefined as T;
    }

    const payload: unknown = await response.json().catch(() => null);

    if (!response.ok) {
        throw toApiError(response.status, payload);
    }

    return payload as T;
}

export const api = {
    get: <T>(path: string) => request<T>('GET', path),
    post: <T>(path: string, body?: unknown) => request<T>('POST', path, body),
    patch: <T>(path: string, body?: unknown) => request<T>('PATCH', path, body),
    delete: <T>(path: string) => request<T>('DELETE', path),
};
