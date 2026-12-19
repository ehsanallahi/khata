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

export interface WriteOptions {
    /**
     * Idempotency-Key for this write (SRS §7). Pass the same key when the
     * user retries the same action (a form that failed on the network keeps
     * its key until it succeeds), so the server runs it once. When omitted,
     * each call gets a fresh key, which still covers this client's own retry.
     */
    idempotencyKey?: string;
}

export const BASE_URL = '/api/v1';

/** A fresh key for one logical write. */
export function newIdempotencyKey(): string {
    return crypto.randomUUID();
}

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

async function send(method: Method, path: string, body: unknown, idempotencyKey: string | null): Promise<Response> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    // FormData (file uploads) sets its own multipart boundary header.
    const multipart = body instanceof FormData;
    if (body !== undefined && !multipart) {
        headers['Content-Type'] = 'application/json';
    }

    if (idempotencyKey !== null) {
        headers['Idempotency-Key'] = idempotencyKey;
    }

    const token = readCookie(XSRF_COOKIE);
    if (token !== null) {
        headers['X-XSRF-TOKEN'] = token;
    }

    return fetch(`${BASE_URL}${path}`, {
        method,
        headers,
        credentials: 'same-origin',
        body: body === undefined ? undefined : multipart ? body : JSON.stringify(body),
    });
}

export async function request<T>(method: Method, path: string, body?: unknown, options: WriteOptions = {}): Promise<T> {
    const write = method !== 'GET';
    const idempotencyKey = write ? (options.idempotencyKey ?? newIdempotencyKey()) : null;

    if (write && readCookie(XSRF_COOKIE) === null) {
        await refreshCsrfCookie();
    }

    let response = await send(method, path, body, idempotencyKey);

    // 419: the CSRF token expired with the session. Refresh it and retry once,
    // with the same idempotency key.
    if (response.status === 419) {
        await refreshCsrfCookie();
        response = await send(method, path, body, idempotencyKey);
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
    post: <T>(path: string, body?: unknown, options?: WriteOptions) => request<T>('POST', path, body, options),
    /** A multipart POST: pass FormData, e.g. for a receipt upload. */
    upload: <T>(path: string, form: FormData, options?: WriteOptions) => request<T>('POST', path, form, options),
    patch: <T>(path: string, body?: unknown, options?: WriteOptions) => request<T>('PATCH', path, body, options),
    delete: <T>(path: string, options?: WriteOptions) => request<T>('DELETE', path, undefined, options),
};
