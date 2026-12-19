import { api, BASE_URL, type WriteOptions } from '@/lib/api';
import { queryString, type CollectionDocument, type Document } from '@/lib/jsonapi';
import type { Account, AccountChanges, AccountInput, AccountResource, LedgerDocument } from './types';

export function toAccount(resource: AccountResource): Account {
    const { children, ...attributes } = resource.attributes;

    return { id: Number(resource.id), ...attributes, children: (children ?? []).map(toAccount) };
}

export const accountsApi = {
    async tree(asOf: string | null): Promise<{ accounts: Account[]; asOf: string }> {
        const document = await api.get<CollectionDocument<AccountResource, { as_of: string }>>(
            `/accounts${queryString({ format: 'tree', as_of: asOf })}`,
        );

        return { accounts: document.data.map(toAccount), asOf: document.meta.as_of };
    },

    async create(input: AccountInput, options?: WriteOptions): Promise<Account> {
        return toAccount((await api.post<Document<AccountResource>>('/accounts', input, options)).data);
    },

    async update(id: number, changes: AccountChanges, options?: WriteOptions): Promise<Account> {
        return toAccount((await api.patch<Document<AccountResource>>(`/accounts/${id}`, changes, options)).data);
    },

    async remove(id: number, options?: WriteOptions): Promise<void> {
        await api.delete<undefined>(`/accounts/${id}`, options);
    },

    ledger(id: number, params: { from?: string | null; to?: string | null; page?: number }): Promise<LedgerDocument> {
        return api.get<LedgerDocument>(`/accounts/${id}/ledger${queryString({ ...params, per_page: 100 })}`);
    },

    exportUrl(asOf: string | null): string {
        return `${BASE_URL}/accounts${queryString({ export: 'csv', as_of: asOf })}`;
    },
};
