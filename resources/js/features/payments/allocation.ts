import { parseAmount } from '@/lib/money';

/**
 * Applying a payment across open documents (FR-5.1, FR-5.2), as the payment
 * dialog holds it: an amount typed per document. The server re-checks all of
 * it under lock; this only keeps the form honest while typing.
 */
export interface OpenDocument {
    id: number;
    number: string | null;
    date: string;
    due: string | null;
    total: bigint;
    open: bigint;
}

export interface AllocationRow {
    documentId: number;
    /** As typed. */
    amount: string;
}

export interface AllocationCheck {
    /** Sum of the parseable row amounts. */
    applied: bigint;
    /** Payment amount minus applied: held as credit when positive. */
    remainder: bigint;
    /** Rows whose amount does not parse or is more than the document's open amount. */
    invalidRows: Set<number>;
    /** More applied than the payment (or credit) carries. */
    overApplied: boolean;
}

/**
 * Fill rows oldest-first (by due date, then date, then number) until the
 * amount runs out: the usual way a customer's payment is applied.
 */
export function applyOldestFirst(amount: bigint, documents: OpenDocument[]): Map<number, bigint> {
    const ordered = [...documents].sort(
        (a, b) =>
            (a.due ?? a.date).localeCompare(b.due ?? b.date) || a.date.localeCompare(b.date) || (a.number ?? '').localeCompare(b.number ?? '') || a.id - b.id,
    );
    const result = new Map<number, bigint>();
    let left = amount;

    for (const document of ordered) {
        if (left <= 0n) {
            break;
        }
        const share = document.open < left ? document.open : left;
        if (share > 0n) {
            result.set(document.id, share);
            left -= share;
        }
    }

    return result;
}

export function checkAllocations(amount: bigint | null, rows: AllocationRow[], documents: OpenDocument[], currency: string): AllocationCheck {
    const open = new Map(documents.map((document) => [document.id, document.open]));
    const invalidRows = new Set<number>();
    let applied = 0n;

    for (const row of rows) {
        const parsed = parseAmount(row.amount, currency);
        if (parsed.kind === 'empty') {
            continue;
        }
        if (parsed.kind === 'invalid' || parsed.minor > (open.get(row.documentId) ?? 0n)) {
            invalidRows.add(row.documentId);
            continue;
        }
        applied += parsed.minor;
    }

    const total = amount ?? 0n;

    return { applied, remainder: total - applied, invalidRows, overApplied: applied > total };
}

/** Non-zero rows for the API, in document order. Call only when the check passed. */
export function toAllocationPayload(rows: AllocationRow[], currency: string): { document_id: number; amount: number }[] {
    const payload: { document_id: number; amount: number }[] = [];
    for (const row of rows) {
        const parsed = parseAmount(row.amount, currency);
        if (parsed.kind === 'amount' && parsed.minor > 0n) {
            payload.push({ document_id: row.documentId, amount: Number(parsed.minor) });
        }
    }

    return payload;
}
