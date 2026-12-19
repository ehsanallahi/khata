import { api, type WriteOptions } from '@/lib/api';
import { queryString, toRecord, type Document, type PaginatedDocument, type PaginationMeta } from '@/lib/jsonapi';
import type {
    CreditNote,
    CreditNotePayload,
    CreditNoteResource,
    Customer,
    CustomerInput,
    CustomerResource,
    Invoice,
    InvoicePayload,
    InvoiceResource,
} from './types';

export type ListParams = Record<string, string | number | null>;

export interface Page<T> {
    items: T[];
    meta: PaginationMeta;
}

async function page<A extends object>(path: string, params: ListParams): Promise<Page<A & { id: number }>> {
    const document = await api.get<PaginatedDocument<{ id: string; attributes: A }>>(`${path}${queryString(params)}`);

    return { items: document.data.map(toRecord), meta: document.meta };
}

async function one<A extends object>(request: Promise<Document<{ id: string; attributes: A }>>): Promise<A & { id: number }> {
    return toRecord((await request).data);
}

export interface PdfLink {
    status: 'ready' | 'rendering';
    /** Present when ready. */
    url?: string;
    expires_at?: string;
}

export const customersApi = {
    list: (params: ListParams) => page<CustomerResource['attributes']>('/customers', params),
    get: (id: number) => one<CustomerResource['attributes']>(api.get(`/customers/${id}`)),
    create: (input: CustomerInput, options?: WriteOptions): Promise<Customer> => one(api.post('/customers', input, options)),
    update: (id: number, input: Partial<CustomerInput>, options?: WriteOptions): Promise<Customer> => one(api.patch(`/customers/${id}`, input, options)),
    remove: async (id: number, options?: WriteOptions): Promise<void> => {
        await api.delete(`/customers/${id}`, options);
    },
};

export const invoicesApi = {
    list: (params: ListParams) => page<InvoiceResource['attributes']>('/invoices', params),
    get: (id: number): Promise<Invoice> => one(api.get(`/invoices/${id}`)),
    create: (payload: InvoicePayload, options?: WriteOptions): Promise<Invoice> => one(api.post('/invoices', payload, options)),
    update: (id: number, payload: InvoicePayload, options?: WriteOptions): Promise<Invoice> => one(api.patch(`/invoices/${id}`, payload, options)),
    remove: async (id: number, options?: WriteOptions): Promise<void> => {
        await api.delete(`/invoices/${id}`, options);
    },
    issue: (id: number, options?: WriteOptions): Promise<Invoice> => one(api.post(`/invoices/${id}/issue`, undefined, options)),
    void: (id: number, date: string | null, options?: WriteOptions): Promise<Invoice> => one(api.post(`/invoices/${id}/void`, { date }, options)),
    send: (id: number, options?: WriteOptions): Promise<Invoice> => one(api.post(`/invoices/${id}/send`, undefined, options)),
    /** 200 with a signed link when the PDF is current, 202 while it renders. */
    pdf: async (id: number): Promise<PdfLink> => (await api.get<{ meta: PdfLink }>(`/invoices/${id}/pdf`)).meta,
};

export const creditNotesApi = {
    list: (params: ListParams) => page<CreditNoteResource['attributes']>('/credit-notes', params),
    get: (id: number): Promise<CreditNote> => one(api.get(`/credit-notes/${id}`)),
    create: (payload: CreditNotePayload, options?: WriteOptions): Promise<CreditNote> => one(api.post('/credit-notes', payload, options)),
    update: (id: number, payload: CreditNotePayload, options?: WriteOptions): Promise<CreditNote> =>
        one(api.patch(`/credit-notes/${id}`, payload, options)),
    remove: async (id: number, options?: WriteOptions): Promise<void> => {
        await api.delete(`/credit-notes/${id}`, options);
    },
    issue: (id: number, allocate: boolean, options?: WriteOptions): Promise<CreditNote> =>
        one(api.post(`/credit-notes/${id}/issue`, { allocate }, options)),
    void: (id: number, date: string | null, options?: WriteOptions): Promise<CreditNote> => one(api.post(`/credit-notes/${id}/void`, { date }, options)),
    allocate: (id: number, body: { invoice_id: number; amount: number; date: string | null }, options?: WriteOptions): Promise<CreditNote> =>
        one(api.post(`/credit-notes/${id}/allocate`, body, options)),
};
