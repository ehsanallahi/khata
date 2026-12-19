import { api, type WriteOptions } from '@/lib/api';
import { queryString, toRecord, type Document, type PaginatedDocument, type PaginationMeta } from '@/lib/jsonapi';
import type {
    BankRule,
    BankRulePayload,
    BankStatement,
    MatchSuggestion,
    Reconciliation,
    ReconciliationWorkspace,
    StatementLine,
    StatementPreview,
} from './types';

function statementFormData(file: File, mapping?: ImportMappingInput): FormData {
    const form = new FormData();
    form.append('file', file);
    if (mapping !== undefined) {
        form.append('mapping', JSON.stringify(mapping));
    }

    return form;
}

type ImportMappingInput = Record<string, unknown>;

export const bankingApi = {
    async statements(bankAccountId: number, page = 1): Promise<{ items: BankStatement[]; meta: PaginationMeta }> {
        const doc = await api.get<PaginatedDocument<{ id: string; attributes: Omit<BankStatement, 'id'> }>>(
            `/bank-accounts/${bankAccountId}/statements${queryString({ page, per_page: 25 })}`,
        );

        return { items: doc.data.map(toRecord), meta: doc.meta };
    },

    async previewStatement(bankAccountId: number, file: File, mapping?: ImportMappingInput): Promise<StatementPreview> {
        const doc = await api.post<Document<{ id: string; attributes: StatementPreview }>>(
            `/bank-accounts/${bankAccountId}/statements/preview`,
            statementFormData(file, mapping),
        );

        return doc.data.attributes;
    },

    async importStatement(
        bankAccountId: number,
        file: File,
        mapping: ImportMappingInput,
        options?: WriteOptions,
    ): Promise<BankStatement> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<BankStatement, 'id'> }>>(
            `/bank-accounts/${bankAccountId}/statements`,
            statementFormData(file, mapping),
            options,
        );

        return toRecord(doc.data);
    },

    deleteStatement: (statementId: number, options?: WriteOptions): Promise<void> =>
        api.delete(`/bank-statements/${statementId}`, options),

    async workspace(bankAccountId: number, statementId?: number | null): Promise<ReconciliationWorkspace> {
        const doc = await api.get<Document<{ id: string; attributes: ReconciliationWorkspace }>>(
            `/bank-accounts/${bankAccountId}/reconciliation${queryString({ statement: statementId ?? null })}`,
        );

        return doc.data.attributes;
    },

    async reconciliations(bankAccountId: number, page = 1): Promise<{ items: Reconciliation[]; meta: PaginationMeta }> {
        const doc = await api.get<PaginatedDocument<{ id: string; attributes: Omit<Reconciliation, 'id'> }>>(
            `/bank-accounts/${bankAccountId}/reconciliations${queryString({ page, per_page: 25 })}`,
        );

        return { items: doc.data.map(toRecord), meta: doc.meta };
    },

    async reconciliation(id: number): Promise<Reconciliation> {
        const doc = await api.get<Document<{ id: string; attributes: Omit<Reconciliation, 'id'> }>>(`/reconciliations/${id}`);

        return toRecord(doc.data);
    },

    async startReconciliation(
        bankAccountId: number,
        payload: { statement_date: string; closing_balance: number },
        options?: WriteOptions,
    ): Promise<Reconciliation> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<Reconciliation, 'id'> }>>(
            `/bank-accounts/${bankAccountId}/reconciliations`,
            payload,
            options,
        );

        return toRecord(doc.data);
    },

    async updateReconciliation(
        id: number,
        payload: { statement_date?: string; closing_balance?: number },
        options?: WriteOptions,
    ): Promise<Reconciliation> {
        const doc = await api.patch<Document<{ id: string; attributes: Omit<Reconciliation, 'id'> }>>(
            `/reconciliations/${id}`,
            payload,
            options,
        );

        return toRecord(doc.data);
    },

    deleteReconciliation: (id: number, options?: WriteOptions): Promise<void> =>
        api.delete(`/reconciliations/${id}`, options),

    async finaliseReconciliation(id: number, options?: WriteOptions): Promise<Reconciliation> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<Reconciliation, 'id'> }>>(
            `/reconciliations/${id}/finalise`,
            undefined,
            options,
        );

        return toRecord(doc.data);
    },

    async unlockReconciliation(id: number, options?: WriteOptions): Promise<Reconciliation> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<Reconciliation, 'id'> }>>(
            `/reconciliations/${id}/unlock`,
            undefined,
            options,
        );

        return toRecord(doc.data);
    },

    async suggestions(lineId: number): Promise<MatchSuggestion[]> {
        const doc = await api.get<Document<{ id: string; attributes: { suggestions: MatchSuggestion[] } }>>(
            `/bank-statement-lines/${lineId}/suggestions`,
        );

        return doc.data.attributes.suggestions;
    },

    async matchLine(
        lineId: number,
        payload: {
            journal_line_ids: number[];
            remainder?: { account_id: number; description?: string | null; fx_rate?: string | null; rule_id?: number | null } | null;
        },
        options?: WriteOptions,
    ): Promise<StatementLine> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<StatementLine, 'id'> }>>(
            `/bank-statement-lines/${lineId}/match`,
            payload,
            options,
        );

        return toRecord(doc.data);
    },

    async createEntry(
        lineId: number,
        payload: { account_id: number; description?: string | null; fx_rate?: string | null; rule_id?: number | null },
        options?: WriteOptions,
    ): Promise<StatementLine> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<StatementLine, 'id'> }>>(
            `/bank-statement-lines/${lineId}/create-entry`,
            payload,
            options,
        );

        return toRecord(doc.data);
    },

    async unmatchLine(lineId: number, options?: WriteOptions): Promise<StatementLine> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<StatementLine, 'id'> }>>(
            `/bank-statement-lines/${lineId}/unmatch`,
            undefined,
            options,
        );

        return toRecord(doc.data);
    },

    async excludeLine(lineId: number, options?: WriteOptions): Promise<StatementLine> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<StatementLine, 'id'> }>>(
            `/bank-statement-lines/${lineId}/exclude`,
            undefined,
            options,
        );

        return toRecord(doc.data);
    },

    async includeLine(lineId: number, options?: WriteOptions): Promise<StatementLine> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<StatementLine, 'id'> }>>(
            `/bank-statement-lines/${lineId}/include`,
            undefined,
            options,
        );

        return toRecord(doc.data);
    },

    async rules(page = 1): Promise<{ items: BankRule[]; meta: PaginationMeta }> {
        const doc = await api.get<PaginatedDocument<{ id: string; attributes: Omit<BankRule, 'id'> }>>(
            `/bank-rules${queryString({ page, per_page: 50 })}`,
        );

        return { items: doc.data.map(toRecord), meta: doc.meta };
    },

    async createRule(payload: BankRulePayload, options?: WriteOptions): Promise<BankRule> {
        const doc = await api.post<Document<{ id: string; attributes: Omit<BankRule, 'id'> }>>('/bank-rules', payload, options);

        return toRecord(doc.data);
    },

    async updateRule(id: number, payload: Partial<BankRulePayload>, options?: WriteOptions): Promise<BankRule> {
        const doc = await api.patch<Document<{ id: string; attributes: Omit<BankRule, 'id'> }>>(`/bank-rules/${id}`, payload, options);

        return toRecord(doc.data);
    },

    deleteRule: (id: number, options?: WriteOptions): Promise<void> => api.delete(`/bank-rules/${id}`, options),
};
