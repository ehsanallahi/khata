import type { AccountType } from '@/features/accounts/types';
import type { ResourceObject } from '@/lib/jsonapi';
import type { Money } from '@/lib/money';

export interface TrialBalanceRow {
    account: { id: number; code: string; name: string; type: AccountType };
    debit: Money;
    credit: Money;
    /** Debit-positive. */
    net: Money;
}

export interface TrialBalanceAttributes {
    from: string | null;
    to: string;
    rows: TrialBalanceRow[];
    total_debit: Money;
    total_credit: Money;
    total_net: Money;
}

export type TrialBalanceResource = ResourceObject<'trial-balances', TrialBalanceAttributes>;
