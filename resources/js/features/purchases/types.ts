import type { Allocation, Attachment, DisplayStatus, DocumentCore, LinePayload } from '@/features/documents/types';
import type { ResourceObject } from '@/lib/jsonapi';
import type { Money } from '@/lib/money';

export interface VendorAttributes {
    name: string;
    email: string | null;
    currency: string;
    payment_terms_days: number;
    payable_account_id: number | null;
    is_archived: boolean;
    /** Derived: what is still open on approved bills. */
    outstanding: Money;
    /** Derived: payments made and not yet applied. */
    credit: Money;
}

export type VendorResource = ResourceObject<'vendors', VendorAttributes>;
export type Vendor = VendorAttributes & { id: number };

export interface VendorInput {
    name: string;
    email: string | null;
    currency: string;
    payment_terms_days: number;
    payable_account_id: number | null;
    is_archived?: boolean;
}

export interface BillAttributes extends DocumentCore {
    vendor: { id: number; name: string } | null;
    bill_date: string;
    due_date: string;
    vendor_reference: string | null;
    approved_at: string | null;
    open: Money;
    paid: Money;
    display_status: DisplayStatus;
    is_overdue: boolean;
    allocations: Allocation[] | null;
    attachments: Attachment[] | null;
}

export type BillResource = ResourceObject<'bills', BillAttributes>;
export type Bill = BillAttributes & { id: number };

export interface BillPayload {
    vendor_id: number;
    bill_date: string;
    due_date: string | null;
    vendor_reference: string | null;
    discount: number;
    fx_rate: string | null;
    notes: string | null;
    lines: LinePayload[];
}

export interface ExpenseAttributes extends DocumentCore {
    vendor: { id: number; name: string } | null;
    bank_account: { id: number; name: string } | null;
    expense_date: string;
    reference: string | null;
    posted_at: string | null;
    attachments: Attachment[] | null;
}

export type ExpenseResource = ResourceObject<'expenses', ExpenseAttributes>;
export type Expense = ExpenseAttributes & { id: number };

export interface ExpensePayload {
    bank_account_id: number;
    vendor_id: number | null;
    expense_date: string;
    reference: string | null;
    fx_rate: string | null;
    notes: string | null;
    lines: LinePayload[];
}
