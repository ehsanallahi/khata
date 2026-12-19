import type { Allocation } from '@/features/documents/types';
import type { ResourceObject } from '@/lib/jsonapi';
import type { Money } from '@/lib/money';

export type PaymentDirection = 'received' | 'made';
export type PaymentStatus = 'draft' | 'posted' | 'reversed';
export const PAYMENT_METHODS = ['bank_transfer', 'cash', 'card', 'cheque', 'other'] as const;
export type PaymentMethod = (typeof PAYMENT_METHODS)[number];

export interface PaymentAttributes {
    number: string | null;
    direction: PaymentDirection;
    party: { type: 'customers' | 'vendors'; id: number; name: string } | null;
    payment_date: string;
    bank_account: { id: number; name: string } | null;
    currency: string;
    fx_rate: string;
    amount: Money;
    base_amount: Money | null;
    /** What moved through the bank; in the bank's currency when it differs from the party's (FR-5.3). */
    bank_amount: Money;
    bank_fx_rate: string | null;
    allocated: Money;
    unallocated: Money;
    method: PaymentMethod;
    reference: string | null;
    notes: string | null;
    status: PaymentStatus;
    journal_entry_id: number | null;
    reversal_entry_id: number | null;
    posted_at: string | null;
    reversed_at: string | null;
    allocations: Allocation[] | null;
}

export type PaymentResource = ResourceObject<'payments', PaymentAttributes>;
export type Payment = PaymentAttributes & { id: number };

export interface PaymentPayload {
    direction: PaymentDirection;
    party_id: number;
    payment_date: string;
    bank_account_id: number;
    amount: number;
    fx_rate: string | null;
    bank_amount: number | null;
    bank_fx_rate: string | null;
    method: PaymentMethod;
    reference: string | null;
    notes: string | null;
    allocations: { document_id: number; amount: number }[];
}

export interface PaymentFilters {
    direction: '' | PaymentDirection;
    status: '' | PaymentStatus;
    from: string;
    to: string;
    q: string;
}
