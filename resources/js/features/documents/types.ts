import type { Money } from '@/lib/money';

/**
 * Shapes shared by invoices, credit notes, bills and expenses (the API's
 * PresentsDocuments trait), allocations and attachments.
 */

export type DocumentStatus = 'draft' | 'issued' | 'approved' | 'posted' | 'void';

/** Lifecycle plus settlement, derived by the server (FR-3.6). */
export type DisplayStatus = DocumentStatus | 'sent' | 'partial' | 'paid' | 'reversed';

export interface DocumentLine {
    line_number: number;
    description: string;
    quantity: string;
    unit_price: Money;
    tax_rate: { id: number; name: string | null; rate: string } | null;
    line_total: Money;
    discount: Money;
    tax: Money;
    net: Money;
    account: { id: number; code?: string; name?: string };
}

export interface DocumentCore {
    number: string | null;
    status: DocumentStatus;
    currency: string;
    fx_rate: string;
    subtotal: Money;
    discount: Money;
    tax: Money;
    total: Money;
    base_total: Money | null;
    notes: string | null;
    journal_entry_id: number | null;
    void_entry_id: number | null;
    voided_at: string | null;
    lines: DocumentLine[] | null;
}

export interface Allocation {
    id: number;
    allocation_date: string;
    amount: Money;
    payment: { id: number; number: string | null } | null;
    credit_note: { id: number; number: string | null } | null;
    invoice: { id: number; number: string | null } | null;
    bill: { id: number; number: string | null } | null;
    fx_entry_id: number | null;
    reversed_at: string | null;
}

export interface Attachment {
    id: number;
    attachable_type: 'bills' | 'expenses';
    attachable_id: number;
    original_name: string;
    mime: string;
    size_bytes: number;
    is_image: boolean;
    /** Signed and short-lived: re-fetch the document for a fresh one. */
    url: string;
    created_at: string;
}

/** A line as the API accepts it. */
export interface LinePayload {
    description: string;
    quantity: string;
    unit_price: number;
    account_id: number;
    tax_rate_id: number | null;
}

/** A tax rate as a line's tax picker offers it. */
export interface TaxOption {
    id: number;
    name: string;
    rate: string;
}

/** A document as the preview pane (and its PDF) lays it out. */
export interface PreviewLine {
    description: string;
    quantity: string;
    unitPrice: bigint;
    taxRate: string | null;
    lineTotal: bigint;
}

export interface PreviewModel {
    title: string;
    stamp: 'draft' | 'void' | null;
    number: string | null;
    numberLabel: string;
    dates: { label: string; value: string }[];
    reference: string | null;
    tenantName: string;
    partyLabel: string;
    party: { name: string; lines: string[]; email: string | null } | null;
    currency: string;
    lines: PreviewLine[];
    subtotal: bigint;
    discount: bigint;
    tax: bigint;
    total: bigint;
    fxNote: string | null;
    notes: string | null;
}

/** The customer or vendor form's values; each feature maps them to its API. */
export interface PartyFormValues {
    name: string;
    email: string | null;
    currency: string;
    payment_terms_days: number;
    control_account_id: number | null;
    address: Record<string, string>;
}

/** Filters on a document list, as the user set them. */
export interface DocumentFilters {
    status: string;
    partyId: number | null;
    from: string;
    to: string;
    q: string;
}
