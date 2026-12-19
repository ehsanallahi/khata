import type { ResourceObject } from '@/lib/jsonapi';
import type { Money } from '@/lib/money';

export type EntryStatus = 'draft' | 'posted';

export interface JournalLine {
    line_number: number;
    account: { id: number; code: string; name: string };
    debit: Money;
    credit: Money;
    base_debit: Money;
    base_credit: Money;
    fx_rate: string;
    memo: string | null;
}

export interface JournalEntryAttributes {
    entry_number: number | null;
    entry_date: string;
    description: string;
    reference: string | null;
    status: EntryStatus;
    source: { type: string; id: number | null; label: string };
    posted_at: string | null;
    reverses_entry_id: number | null;
    reversed_by_entry_id: number | null;
    total_debit: Money;
    total_credit: Money;
    lines: JournalLine[];
}

export type JournalEntryResource = ResourceObject<'journal-entries', JournalEntryAttributes>;

export interface JournalEntry extends JournalEntryAttributes {
    id: number;
}

export interface EntryPayloadLine {
    account_id: number;
    debit?: number;
    credit?: number;
    memo: string | null;
}

export interface EntryPayload {
    entry_date: string;
    description: string;
    reference: string | null;
    lines: EntryPayloadLine[];
}

/** List filters as the user entered them (amounts still as typed). */
export interface JournalFilters {
    from: string;
    to: string;
    status: '' | EntryStatus;
    account: number | null;
    q: string;
    amountMin: string;
    amountMax: string;
}
