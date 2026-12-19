import type { PaginatedDocument, ResourceObject } from '@/lib/jsonapi';
import type { Money } from '@/lib/money';

export const ACCOUNT_TYPES = ['asset', 'liability', 'equity', 'income', 'expense'] as const;
export type AccountType = (typeof ACCOUNT_TYPES)[number];

export interface AccountAttributes {
    code: string;
    name: string;
    type: AccountType;
    subtype: string | null;
    parent_id: number | null;
    currency: string | null;
    is_postable: boolean;
    is_archived: boolean;
    /** Derived: flagged postable and no children (FR-1.3). */
    postable: boolean;
    is_system: boolean;
    has_children: boolean;
    depth: number;
    /** Normal-signed for the type, rolled up from sub-accounts. */
    balance: Money;
    children?: AccountResource[];
}

export type AccountResource = ResourceObject<'accounts', AccountAttributes>;

/** An account as the store keeps it: numeric id, children resolved. */
export interface Account extends Omit<AccountAttributes, 'children'> {
    id: number;
    children: Account[];
}

export interface AccountInput {
    code: string;
    name: string;
    type: AccountType;
    parent_id: number | null;
    currency: string | null;
    is_postable: boolean;
}

export type AccountChanges = Partial<AccountInput> & { is_archived?: boolean };

export interface LedgerLineAttributes {
    entry_id: number;
    entry_number: number;
    entry_date: string;
    description: string;
    reference: string | null;
    memo: string | null;
    debit: Money;
    credit: Money;
    balance: Money;
}

export type LedgerLineResource = ResourceObject<'ledger-lines', LedgerLineAttributes>;

export interface LedgerMeta {
    account: { id: number; code: string; name: string; type: AccountType };
    opening_balance: Money;
    closing_balance: Money;
}

export type LedgerDocument = PaginatedDocument<LedgerLineResource, LedgerMeta>;
