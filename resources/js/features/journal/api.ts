import { api, BASE_URL, type WriteOptions } from '@/lib/api';
import { queryString, type Document, type PaginatedDocument } from '@/lib/jsonapi';
import type { EntryPayload, JournalEntry, JournalEntryResource } from './types';

export type ListParams = Record<string, string | number | null>;

function toEntry(resource: JournalEntryResource): JournalEntry {
    return { id: Number(resource.id), ...resource.attributes };
}

async function one(request: Promise<Document<JournalEntryResource>>): Promise<JournalEntry> {
    return toEntry((await request).data);
}

export const journalApi = {
    async list(params: ListParams): Promise<{ entries: JournalEntry[]; meta: PaginatedDocument<JournalEntryResource>['meta'] }> {
        const document = await api.get<PaginatedDocument<JournalEntryResource>>(`/journal-entries${queryString(params)}`);

        return { entries: document.data.map(toEntry), meta: document.meta };
    },

    get: (id: number) => one(api.get(`/journal-entries/${id}`)),

    create: (payload: EntryPayload, options?: WriteOptions) => one(api.post('/journal-entries', payload, options)),

    update: (id: number, payload: EntryPayload, options?: WriteOptions) => one(api.patch(`/journal-entries/${id}`, payload, options)),

    async remove(id: number, options?: WriteOptions): Promise<void> {
        await api.delete<undefined>(`/journal-entries/${id}`, options);
    },

    post: (id: number, options?: WriteOptions) => one(api.post(`/journal-entries/${id}/post`, undefined, options)),

    reverse: (id: number, body: { date: string; description: string | null }, options?: WriteOptions) =>
        one(api.post(`/journal-entries/${id}/reverse`, body, options)),

    exportUrl: (params: ListParams) => `${BASE_URL}/journal-entries${queryString({ ...params, export: 'csv', page: null })}`,
};
