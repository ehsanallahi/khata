import { parseAmount, toInput, type ParsedAmount } from '@/lib/money';
import type { EntryPayloadLine, JournalEntry } from './types';

/**
 * The journal entry grid's model (SRS §8), kept out of the component so the
 * balance rules are unit-tested (SRS §9 coverage). Amount cells hold what
 * the user typed; parsing to minor units is exact (bigint).
 *
 * The server is the authority — the domain object refuses an unbalanced
 * entry whatever the grid says — but the grid shows the same answer live.
 */

export interface GridLine {
    /** Stable key for v-for; never sent to the server. */
    key: number;
    accountId: number | null;
    memo: string;
    debit: string;
    credit: string;
}

export type LineIssue = 'account' | 'amount' | 'both_sides' | 'invalid_debit' | 'invalid_credit';

export interface GridTotals {
    debit: bigint;
    credit: bigint;
    /** Debits minus credits; zero when balanced. */
    difference: bigint;
}

let nextKey = 1;

export function emptyLine(): GridLine {
    return { key: nextKey++, accountId: null, memo: '', debit: '', credit: '' };
}

export function emptyLines(count = 2): GridLine[] {
    return Array.from({ length: count }, emptyLine);
}

/** A row the user has not touched at all. Blank rows are ignored, not errors. */
export function isBlank(line: GridLine): boolean {
    return line.accountId === null && line.memo.trim() === '' && line.debit.trim() === '' && line.credit.trim() === '';
}

function amountOf(parsed: ParsedAmount): bigint {
    return parsed.kind === 'amount' ? parsed.minor : 0n;
}

/**
 * Typing into one side clears the other: debit and credit are mutually
 * exclusive on a line.
 */
export function withAmount(line: GridLine, side: 'debit' | 'credit', value: string): GridLine {
    const other = side === 'debit' ? 'credit' : 'debit';

    return { ...line, [side]: value, [other]: value.trim() === '' ? line[other] : '' };
}

export function lineIssues(line: GridLine, currency: string): LineIssue[] {
    if (isBlank(line)) {
        return [];
    }

    const issues: LineIssue[] = [];
    const debit = parseAmount(line.debit, currency);
    const credit = parseAmount(line.credit, currency);

    if (line.accountId === null) {
        issues.push('account');
    }
    if (debit.kind === 'invalid') {
        issues.push('invalid_debit');
    }
    if (credit.kind === 'invalid') {
        issues.push('invalid_credit');
    }

    const hasDebit = amountOf(debit) > 0n;
    const hasCredit = amountOf(credit) > 0n;

    if (hasDebit && hasCredit) {
        issues.push('both_sides');
    } else if (!hasDebit && !hasCredit && debit.kind !== 'invalid' && credit.kind !== 'invalid') {
        issues.push('amount');
    }

    return issues;
}

export function totals(lines: GridLine[], currency: string): GridTotals {
    let debit = 0n;
    let credit = 0n;

    for (const line of lines) {
        debit += amountOf(parseAmount(line.debit, currency));
        credit += amountOf(parseAmount(line.credit, currency));
    }

    return { debit, credit, difference: debit - credit };
}

/**
 * FR-2.1: at least two lines, every non-blank line complete and valid, and
 * debits equal to credits (and not both zero).
 */
export function canSave(lines: GridLine[], currency: string): boolean {
    const used = lines.filter((line) => !isBlank(line));
    if (used.length < 2 || used.some((line) => lineIssues(line, currency).length > 0)) {
        return false;
    }

    const sums = totals(used, currency);

    return sums.difference === 0n && sums.debit > 0n;
}

/**
 * The API's line shape, blank rows dropped. Each amount is at most
 * MAX_AMOUNT (< 2^53), so turning the bigint into a number is exact.
 */
export function toPayloadLines(lines: GridLine[], currency: string): EntryPayloadLine[] {
    return lines
        .filter((line) => !isBlank(line))
        .map((line) => {
            const debit = amountOf(parseAmount(line.debit, currency));
            const credit = amountOf(parseAmount(line.credit, currency));
            const memo = line.memo.trim();

            return {
                account_id: line.accountId ?? 0,
                ...(debit > 0n ? { debit: Number(debit) } : { credit: Number(credit) }),
                memo: memo === '' ? null : memo,
            };
        });
}

/** Grid rows for an existing draft. */
export function fromEntry(entry: JournalEntry): GridLine[] {
    return entry.lines.map((line) => ({
        key: nextKey++,
        accountId: line.account.id,
        memo: line.memo ?? '',
        debit: line.debit.amount > 0 ? toInput(line.debit.amount, line.debit.currency) : '',
        credit: line.credit.amount > 0 ? toInput(line.credit.amount, line.credit.currency) : '',
    }));
}
