import { api, type WriteOptions } from '@/lib/api';
import { queryString, toRecord, type Document, type PaginatedDocument, type PaginationMeta } from '@/lib/jsonapi';
import type { Bill, BillPayload, BillResource, Expense, ExpensePayload, ExpenseResource, Vendor, VendorInput, VendorResource } from './types';

type ListParams = Record<string, string | number | null>;

async function page<A extends object>(path: string, params: ListParams): Promise<{ items: (A & { id: number })[]; meta: PaginationMeta }> {
    const document = await api.get<PaginatedDocument<{ id: string; attributes: A }>>(`${path}${queryString(params)}`);

    return { items: document.data.map(toRecord), meta: document.meta };
}

async function one<A extends object>(request: Promise<Document<{ id: string; attributes: A }>>): Promise<A & { id: number }> {
    return toRecord((await request).data);
}

export const vendorsApi = {
    list: (params: ListParams) => page<VendorResource['attributes']>('/vendors', params),
    get: (id: number): Promise<Vendor> => one(api.get(`/vendors/${id}`)),
    create: (input: VendorInput, options?: WriteOptions): Promise<Vendor> => one(api.post('/vendors', input, options)),
    update: (id: number, input: Partial<VendorInput>, options?: WriteOptions): Promise<Vendor> => one(api.patch(`/vendors/${id}`, input, options)),
    remove: async (id: number, options?: WriteOptions): Promise<void> => {
        await api.delete(`/vendors/${id}`, options);
    },
};

export const billsApi = {
    list: (params: ListParams) => page<BillResource['attributes']>('/bills', params),
    get: (id: number): Promise<Bill> => one(api.get(`/bills/${id}`)),
    create: (payload: BillPayload, options?: WriteOptions): Promise<Bill> => one(api.post('/bills', payload, options)),
    update: (id: number, payload: BillPayload, options?: WriteOptions): Promise<Bill> => one(api.patch(`/bills/${id}`, payload, options)),
    remove: async (id: number, options?: WriteOptions): Promise<void> => {
        await api.delete(`/bills/${id}`, options);
    },
    approve: (id: number, options?: WriteOptions): Promise<Bill> => one(api.post(`/bills/${id}/approve`, undefined, options)),
    void: (id: number, date: string | null, options?: WriteOptions): Promise<Bill> => one(api.post(`/bills/${id}/void`, { date }, options)),
};

export const expensesApi = {
    list: (params: ListParams) => page<ExpenseResource['attributes']>('/expenses', params),
    get: (id: number): Promise<Expense> => one(api.get(`/expenses/${id}`)),
    /** Records and posts in one step (FR-4.2). */
    record: (payload: ExpensePayload, options?: WriteOptions): Promise<Expense> => one(api.post('/expenses', payload, options)),
    void: (id: number, date: string | null, options?: WriteOptions): Promise<Expense> => one(api.post(`/expenses/${id}/void`, { date }, options)),
};
