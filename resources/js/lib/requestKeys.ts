import { newIdempotencyKey } from './api';

/**
 * Idempotency keys for a screen that can send several different writes (SRS §7).
 * The same request gets the same key, so a retry after a timeout is replayed
 * rather than applied twice. A different request gets a new key, because the
 * server refuses a key reused for a different body (idempotency_key_reused).
 */
export function createRequestKeys(): { keyFor: (request: unknown) => string; reset: () => void } {
    let keys = new Map<string, string>();

    return {
        keyFor(request: unknown): string {
            const fingerprint = JSON.stringify(request);
            let key = keys.get(fingerprint);
            if (key === undefined) {
                key = newIdempotencyKey();
                keys.set(fingerprint, key);
            }

            return key;
        },
        reset(): void {
            keys = new Map();
        },
    };
}
