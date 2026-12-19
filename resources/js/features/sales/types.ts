import type { Allocation, DisplayStatus, DocumentCore, LinePayload } from '@/features/documents/types';
import type { ResourceObject } from '@/lib/jsonapi';
import type { Money } from '@/lib/money';

export interface Address {
    line1?: string | null;
    line2?: string | null;
    city?: string | null;
    region?: string | null;
    postal_code?: string | null;
    country?: string | null;
}

export const ADDRESS_FIELDS = ['line1', 'line2', 'city', 'region', 'postal_code', 'country'] as const;

export interface CustomerAttributes {
    name: string;
    email: string | null;
    billing_address: Address | null;
    currency: string;
    payment_terms_days: number;
    receivable_account_id: number | null;
    is_archived: boolean;
    /** Derived: what is still open on issued invoices. */
    outstanding: Money;
    /** Derived: unapplied payments and credit notes. */
    credit: Money;
}

export type CustomerResource = ResourceObject<'customers', CustomerAttributes>;
export type Customer = CustomerAttributes & { id: number };

export interface CustomerInput {
    name: string;
    email: string | null;
    billing_address: Address | null;
    currency: string;
    payment_terms_days: number;
    receivable_account_id: number | null;
    is_archived?: boolean;
}

export interface InvoiceAttributes extends DocumentCore {
    customer: { id: number; name: string; email: string | null } | null;
    issue_date: string;
    due_date: string;
    reference: string | null;
    issued_at: string | null;
    sent_at: string | null;
    open: Money;
    paid: Money;
    display_status: DisplayStatus;
    is_overdue: boolean;
    allocations: Allocation[] | null;
}

export type InvoiceResource = ResourceObject<'invoices', InvoiceAttributes>;
export type Invoice = InvoiceAttributes & { id: number };

export interface InvoicePayload {
    customer_id: number;
    issue_date: string;
    due_date: string | null;
    reference: string | null;
    discount: number;
    fx_rate: string | null;
    notes: string | null;
    lines: LinePayload[];
}

export interface CreditNoteAttributes extends DocumentCore {
    customer: { id: number; name: string } | null;
    invoice: { id: number; number: string | null } | null;
    issue_date: string;
    reference: string | null;
    issued_at: string | null;
    unallocated: Money;
    allocations: Allocation[] | null;
}

export type CreditNoteResource = ResourceObject<'credit-notes', CreditNoteAttributes>;
export type CreditNote = CreditNoteAttributes & { id: number };

export interface CreditNotePayload {
    customer_id: number;
    invoice_id: number | null;
    issue_date: string;
    reference: string | null;
    discount: number;
    fx_rate: string | null;
    notes: string | null;
    lines: LinePayload[];
}

/** Invoice list status filter: stored or derived (the API's ListDocumentsRequest). */
export type InvoiceFilter = '' | 'draft' | 'open' | 'unpaid' | 'partial' | 'overdue' | 'paid' | 'void';
