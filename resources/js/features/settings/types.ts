import type { ResourceObject } from '@/lib/jsonapi';

export type PeriodStatus = 'open' | 'closed' | 'locked';

export interface PeriodAttributes {
    starts_on: string;
    ends_on: string;
    status: PeriodStatus;
    fiscal_year: { id: number; starts_on: string; ends_on: string; status: 'open' | 'closed'; closing_entry_id: number | null };
}

export type PeriodResource = ResourceObject<'periods', PeriodAttributes>;

export interface Period extends PeriodAttributes {
    id: number;
}

export type PeriodAction = 'close' | 'reopen' | 'lock';

export interface TaxRateAttributes {
    name: string;
    /** Percentage, four places: "17.5000". */
    rate: string;
    collected_account_id: number | null;
    paid_account_id: number | null;
    effective_from: string | null;
    is_archived: boolean;
}

export type TaxRateResource = ResourceObject<'tax-rates', TaxRateAttributes>;

export interface TaxRate extends TaxRateAttributes {
    id: number;
}

export interface TaxRateInput {
    name: string;
    rate: string;
    collected_account_id: number | null;
    paid_account_id: number | null;
    is_archived?: boolean;
}

export interface BankAccountAttributes {
    name: string;
    currency: string;
    account: { id: number; code: string; name: string } | null;
    last_reconciled_on: string | null;
    is_archived: boolean;
}

export type BankAccountResource = ResourceObject<'bank-accounts', BankAccountAttributes>;

export interface BankAccount extends BankAccountAttributes {
    id: number;
}

export interface BankAccountInput {
    name: string;
    account_id: number;
    currency: string;
    is_archived?: boolean;
}

export interface ExchangeRateAttributes {
    /** The foreign currency. */
    base: string;
    /** The tenant's base currency: 1 base = rate quote. */
    quote: string;
    rate: string;
    rate_date: string;
    created_at: string;
}

export type ExchangeRateResource = ResourceObject<'exchange-rates', ExchangeRateAttributes>;

export interface ExchangeRate extends ExchangeRateAttributes {
    id: number;
}

export interface ExchangeRateInput {
    currency: string;
    rate: string;
    rate_date: string;
}
