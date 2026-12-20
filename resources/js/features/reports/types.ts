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

export type CompareMode = '' | 'previous' | 'prior_year';

export interface ComparativeAccountRow {
    account_id: number;
    code: string;
    name: string;
    amount: Money;
    compare: Money | null;
}

export interface ProfitLossAttributes {
    from: string;
    to: string;
    compare_from: string | null;
    compare_to: string | null;
    income: ComparativeAccountRow[];
    expenses: ComparativeAccountRow[];
    total_income: Money;
    total_expenses: Money;
    net_profit: Money;
    compare_total_income: Money | null;
    compare_total_expenses: Money | null;
    compare_net_profit: Money | null;
}

export interface BalanceSheetAttributes {
    as_of: string;
    compare_as_of: string | null;
    assets: ComparativeAccountRow[];
    liabilities: ComparativeAccountRow[];
    equity: ComparativeAccountRow[];
    current_earnings: Money;
    compare_current_earnings: Money | null;
    total_assets: Money;
    total_liabilities: Money;
    total_equity: Money;
    total_liabilities_and_equity: Money;
    compare_total_assets: Money | null;
    compare_total_liabilities: Money | null;
    compare_total_equity: Money | null;
    compare_total_liabilities_and_equity: Money | null;
}

export interface GeneralLedgerLine {
    line_id: number;
    entry_id: number;
    entry_number: number;
    entry_date: string;
    description: string;
    reference: string | null;
    memo: string | null;
    debit: Money;
    credit: Money;
    running: Money;
}

export interface GeneralLedgerAttributes {
    account: { id: number; code: string; name: string; type: AccountType };
    from: string;
    to: string;
    opening: Money;
    closing: Money;
    lines: GeneralLedgerLine[];
    meta: { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null };
}

export interface AgedPartyRow {
    party_id: number;
    name: string;
    current: Money;
    days_1_30: Money;
    days_31_60: Money;
    days_61_90: Money;
    over_90: Money;
    total: Money;
}

export interface AgedReportAttributes {
    kind: 'receivables' | 'payables';
    as_of: string;
    parties: AgedPartyRow[];
    totals: {
        current: Money;
        days_1_30: Money;
        days_31_60: Money;
        days_61_90: Money;
        over_90: Money;
        total: Money;
    };
}

export interface TaxSummaryRow {
    tax_rate_id: number | null;
    name: string;
    rate: string | null;
    sales_net: Money;
    collected_tax: Money;
    purchases_net: Money;
    paid_tax: Money;
    net_tax: Money;
}

export interface TaxSummaryAttributes {
    from: string;
    to: string;
    rows: TaxSummaryRow[];
    totals: {
        sales_net: Money;
        collected_tax: Money;
        purchases_net: Money;
        paid_tax: Money;
        net_tax: Money;
    };
}
