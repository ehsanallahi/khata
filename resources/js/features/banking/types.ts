import type { Money } from '@/lib/money';

export type StatementLineStatus = 'unmatched' | 'matched' | 'excluded';
export type ReconciliationStatus = 'open' | 'finalised';
export type BankRuleField = 'description' | 'reference';
export type BankRuleOperator = 'contains' | 'starts_with' | 'ends_with' | 'equals';
export type SuggestionConfidence = 'high' | 'medium' | 'low';

export interface ImportMapping {
    delimiter: string;
    header_rows: number;
    date_column: number;
    date_format: string;
    description_columns: number[];
    reference_column: number | null;
    amount_mode: 'signed' | 'split';
    amount_column: number | null;
    in_column: number | null;
    out_column: number | null;
    negate: boolean;
    balance_column: number | null;
    decimal_separator: '.' | ',';
}

export interface PreviewRow {
    row: number;
    date: string;
    description: string;
    reference: string | null;
    amount: number;
    balance: number | null;
}

export interface StatementPreview {
    mapping: ImportMapping;
    mapping_source: 'given' | 'saved' | 'guessed';
    header: string[];
    raw: string[][];
    rows: PreviewRow[];
    errors: { row: number; message: string }[];
    total: number;
    duplicates: number;
    ignored: number;
}

export interface BankStatement {
    id: number;
    bank_account_id: number;
    filename: string;
    imported_at: string;
    period_start: string;
    period_end: string;
    closing_balance: Money | null;
    line_count: number;
    skipped_count: number;
}

export interface JournalLineCandidate {
    id: number;
    entry_id: number;
    entry_number: number | null;
    date: string;
    description: string;
    reference: string | null;
    memo: string | null;
    source: { type: string; id: number | null };
    amount: Money;
}

export interface RuleProposal {
    rule_id: number;
    rule_name: string;
    account: { id: number; code: string; name: string } | null;
    description: string;
}

export interface StatementLine {
    id: number;
    statement_id: number;
    date: string;
    description: string;
    reference: string | null;
    amount: Money;
    running_balance: Money | null;
    status: StatementLineStatus;
    reconciliation_id: number | null;
    matches: JournalLineCandidate[];
    proposal: RuleProposal | null;
    in_scope?: boolean;
}

export interface MatchSuggestion {
    journal_line_ids: number[];
    score: number;
    confidence: SuggestionConfidence;
    lines: JournalLineCandidate[];
}

export interface ReconciliationSummary {
    opening: Money | null;
    closing: Money | null;
    cleared: Money | null;
    difference: Money | null;
    statement_total: Money | null;
    statement_difference: Money | null;
    ledger_balance: Money | null;
    unmatched: number;
    matched: number;
    excluded: number;
}

export interface Reconciliation {
    id: number;
    statement_date: string;
    opening_balance: Money;
    closing_balance: Money;
    status: ReconciliationStatus;
    finalised_at: string | null;
    bank_account?: { id: number; name: string; currency: string };
    cleared?: Money;
    difference?: Money;
    matched?: number;
    excluded?: number;
    unmatched?: number;
    lines?: StatementLine[];
}

export interface ReconciliationWorkspace {
    bank_account: {
        id: number;
        name: string;
        currency: string;
        last_reconciled_on: string | null;
    };
    reconciliation: Reconciliation | null;
    statement_date: string;
    summary: ReconciliationSummary;
    lines: StatementLine[];
    candidates: JournalLineCandidate[];
    truncated: { lines: boolean; candidates: boolean };
}

export interface BankRule {
    id: number;
    name: string;
    bank_account: { id: number; name: string } | null;
    priority: number;
    match_field: BankRuleField;
    match_operator: BankRuleOperator;
    match_value: string;
    target_account: { id: number; code: string; name: string } | null;
    set_description: string | null;
    is_active: boolean;
}

export interface BankRulePayload {
    name: string;
    bank_account_id: number | null;
    priority: number;
    match_field: BankRuleField;
    match_operator: BankRuleOperator;
    match_value: string;
    target_account_id: number;
    set_description: string | null;
    is_active: boolean;
}
