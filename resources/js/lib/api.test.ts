import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError, api } from './api';

function jsonResponse(status: number, body: unknown): Response {
    return new Response(body === null ? null : JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

function clearCookies(): void {
    for (const cookie of document.cookie.split('; ')) {
        const name = cookie.split('=')[0];
        if (name) {
            document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
        }
    }
}

describe('api client', () => {
    let fetchMock: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);
        clearCookies();
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('prefixes /api/v1, sends cookies and asks for JSON', async () => {
        fetchMock.mockResolvedValueOnce(jsonResponse(200, { data: [] }));

        await expect(api.get('/accounts')).resolves.toEqual({ data: [] });

        const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
        expect(url).toBe('/api/v1/accounts');
        expect(init.credentials).toBe('same-origin');
        expect((init.headers as Record<string, string>).Accept).toBe('application/json');
    });

    it('fetches the CSRF cookie before the first mutating request', async () => {
        fetchMock.mockImplementation(async (url: string) => {
            if (url === '/sanctum/csrf-cookie') {
                document.cookie = 'XSRF-TOKEN=abc%3D%3D; path=/';
                return new Response(null, { status: 204 });
            }
            return jsonResponse(200, { ok: true });
        });

        await api.post('/auth/login', { email: 'a@b.test' });

        expect(fetchMock.mock.calls.map((call) => call[0])).toEqual(['/sanctum/csrf-cookie', '/api/v1/auth/login']);
        const init = fetchMock.mock.calls[1]?.[1] as RequestInit;
        expect((init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('abc==');
        expect(init.body).toBe(JSON.stringify({ email: 'a@b.test' }));
    });

    it('sends an Idempotency-Key on writes and keeps it for the 419 retry', async () => {
        document.cookie = 'XSRF-TOKEN=stale; path=/';
        fetchMock
            .mockResolvedValueOnce(jsonResponse(419, {}))
            .mockResolvedValueOnce(new Response(null, { status: 204 }))
            .mockResolvedValueOnce(jsonResponse(201, { ok: true }));

        await api.post('/journal-entries', {}, { idempotencyKey: 'save-1' });

        const keys = fetchMock.mock.calls
            .filter((call) => call[0] === '/api/v1/journal-entries')
            .map((call) => ((call[1] as RequestInit).headers as Record<string, string>)['Idempotency-Key']);
        expect(keys).toEqual(['save-1', 'save-1']);
    });

    it('generates a key per write when none is given, and none for reads', async () => {
        document.cookie = 'XSRF-TOKEN=t; path=/';
        fetchMock.mockImplementation(async () => jsonResponse(200, {}));

        await api.post('/a');
        await api.post('/a');
        await api.get('/a');

        const keys = fetchMock.mock.calls.map((call) => ((call[1] as RequestInit).headers as Record<string, string>)['Idempotency-Key']);
        expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/);
        expect(keys[1]).not.toBe(keys[0]);
        expect(keys[2]).toBeUndefined();
    });

    it('does not fetch the CSRF cookie for GET requests', async () => {
        fetchMock.mockResolvedValueOnce(jsonResponse(200, {}));

        await api.get('/auth/me');

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('refreshes the CSRF cookie and retries once on 419', async () => {
        document.cookie = 'XSRF-TOKEN=stale; path=/';
        fetchMock
            .mockResolvedValueOnce(jsonResponse(419, { message: 'CSRF token mismatch.' }))
            .mockResolvedValueOnce(new Response(null, { status: 204 }))
            .mockResolvedValueOnce(jsonResponse(200, { ok: true }));

        await expect(api.post('/auth/logout')).resolves.toEqual({ ok: true });
        expect(fetchMock.mock.calls.map((call) => call[0])).toEqual([
            '/api/v1/auth/logout',
            '/sanctum/csrf-cookie',
            '/api/v1/auth/logout',
        ]);
    });

    it('resolves undefined for 204 No Content', async () => {
        document.cookie = 'XSRF-TOKEN=t; path=/';
        fetchMock.mockResolvedValueOnce(new Response(null, { status: 204 }));

        await expect(api.post('/auth/logout')).resolves.toBeUndefined();
    });

    it('throws an ApiError carrying the domain-rule code', async () => {
        fetchMock.mockResolvedValueOnce(jsonResponse(422, { message: 'Period is closed.', code: 'period_closed' }));

        const error = await api.get('/x').catch((caught: unknown) => caught);

        expect(error).toBeInstanceOf(ApiError);
        expect(error).toMatchObject({ status: 422, code: 'period_closed', message: 'Period is closed.' });
    });

    it('exposes field-keyed validation errors', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse(422, { message: 'Invalid.', errors: { email: ['The email field is required.'] } }),
        );

        const error = (await api.get('/x').catch((caught: unknown) => caught)) as ApiError;

        expect(error.code).toBeNull();
        expect(error.fieldErrors).toEqual({ email: ['The email field is required.'] });
    });

    it('survives an error response with no JSON body', async () => {
        fetchMock.mockResolvedValueOnce(new Response('<html>Bad gateway</html>', { status: 502 }));

        const error = (await api.get('/x').catch((caught: unknown) => caught)) as ApiError;

        expect(error).toBeInstanceOf(ApiError);
        expect(error.status).toBe(502);
        expect(error.code).toBeNull();
    });
    it('sends an upload as multipart, leaving the boundary header to the browser', async () => {
        document.cookie = 'XSRF-TOKEN=token';
        fetchMock.mockResolvedValueOnce(jsonResponse(201, { data: {} }));
        const form = new FormData();
        form.append('file', new Blob(['%PDF-1.4'], { type: 'application/pdf' }), 'receipt.pdf');

        await api.upload('/bills/1/attachments', form);

        const [, init] = fetchMock.mock.calls[0] as [string, RequestInit];
        const headers = init.headers as Record<string, string>;
        expect(init.body).toBe(form);
        expect(headers['Content-Type']).toBeUndefined();
        expect(headers['Idempotency-Key']).toMatch(/[0-9a-f-]{36}/);
    });
});
