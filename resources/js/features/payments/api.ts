import { api, type WriteOptions } from '@/lib/api';
import { queryString, toRecord, type Document, type PaginatedDocument, type PaginationMeta } from '@/lib/jsonapi';
import type { Money } from '@/lib/money';
import type { OpenDocument } from './allocation';
import type { Payment, PaymentDirection, PaymentPayload, PaymentResource } from './types';

type ListParams = Record<string, string | number | null>;

async function one(request: Promise<Document<PaymentResource>>): Promise<Payment> {
    return toRecord((await request).data);
}

interface OpenDocumentAttributes {
    number: string | null;
    issue_date?: string;
    bill_date?: string;
    due_date: string;
    total: Money;
    open: Money;
}

export const paymentsApi = {
    async list(params: ListParams): Promise<{ items: Payment[]; meta: PaginationMeta }> {
        const document = await api.get<PaginatedDocument<PaymentResource>>(`/payments${queryString(params)}`);

        return { items: document.data.map(toRecord), meta: document.meta };
    },

    get: (id: number) => one(api.get(`/payments/${id}`)),

    record: (payload: PaymentPayload, options?: WriteOptions) => one(api.post('/payments', payload, options)),

    allocate: (id: number, body: { allocations: { document_id: number; amount: number }[]; date: string | null }, options?: WriteOptions) =>
        one(api.post(`/payments/${id}/allocate`, body, options)),

    reverse: (id: number, date: string | null, options?: WriteOptions) => one(api.post(`/payments/${id}/reverse`, { date }, options)),

    /**
     * A party's documents with something still open (the API's derived
     * "open" filter): invoices for money received, bills for money paid.
     */
    async openDocuments(direction: PaymentDirection, partyId: number): Promise<OpenDocument[]> {
        const path = direction === 'received' ? '/invoices' : '/bills';
        const document = await api.get<PaginatedDocument<{ id: string; attributes: OpenDocumentAttributes }>>(
            `${path}${queryString({ status: 'open', party_id: partyId, sort: 'due_date', per_page: 200 })}`,
        );

        return document.data.map((resource) => ({
            id: Number(resource.id),
            number: resource.attributes.number,
            date: resource.attributes.issue_date ?? resource.attributes.bill_date ?? '',
            due: resource.attributes.due_date,
            total: BigInt(resource.attributes.total.amount),
            open: BigInt(resource.attributes.open.amount),
        }));
    },
};
