import type { ResourceObject } from '@/lib/jsonapi';

export type PeriodStatus = 'open' | 'closed' | 'locked';

export interface PeriodAttributes {
    starts_on: string;
    ends_on: string;
    status: PeriodStatus;
    fiscal_year: { id: number; starts_on: string; ends_on: string; status: 'open' | 'closed' };
}

export type PeriodResource = ResourceObject<'periods', PeriodAttributes>;

export interface Period extends PeriodAttributes {
    id: number;
}

export type PeriodAction = 'close' | 'reopen' | 'lock';
