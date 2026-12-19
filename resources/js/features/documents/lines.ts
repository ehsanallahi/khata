import { parseAmount, toInput } from '@/lib/money';
import { calculate, type Calculation, type CalculatorLine } from './calculator';
import type { DocumentLine, LinePayload, TaxOption } from './types';

/**
 * Document lines as the editor holds them: amounts and quantities exactly as
 * typed, so a half-typed "12." is not lost, and a stable key per row.
 */
export interface EditorLine {
    key: number;
    description: string;
    accountId: number | null;
    quantity: string;
    unitPrice: string;
    taxRateId: number | null;
}

export interface LineIssues {
    description: boolean;
    account: boolean;
    quantity: boolean;
    unitPrice: boolean;
}

let nextKey = 1;

/** Quantity as the API accepts it: up to 10 digits, 4 places, above zero. */
const QUANTITY = /^\d{1,10}(\.\d{1,4})?$/;

export function blankLine(defaults: Partial<Pick<EditorLine, 'accountId' | 'taxRateId'>> = {}): EditorLine {
    return {
        key: nextKey++,
        description: '',
        accountId: defaults.accountId ?? null,
        quantity: '1',
        unitPrice: '',
        taxRateId: defaults.taxRateId ?? null,
    };
}

/** "2.5000" → "2.5": the API stores four places. */
export function trimQuantity(quantity: string): string {
    return quantity.includes('.') ? quantity.replace(/\.?0+$/, '') : quantity;
}

export function fromDocumentLines(lines: DocumentLine[], currency: string): EditorLine[] {
    return lines.map((line) => ({
        key: nextKey++,
        description: line.description,
        accountId: line.account.id,
        quantity: trimQuantity(line.quantity),
        unitPrice: toInput(line.unit_price.amount, currency),
        taxRateId: line.tax_rate?.id ?? null,
    }));
}

function unitPriceMinor(line: EditorLine, currency: string): bigint | null {
    const parsed = parseAmount(line.unitPrice, currency);

    // Empty is not zero: a line needs a price, even if it is 0.00.
    return parsed.kind === 'amount' ? parsed.minor : null;
}

export function lineIssues(line: EditorLine, currency: string): LineIssues {
    const quantity = line.quantity.trim();

    return {
        description: line.description.trim() === '',
        account: line.accountId === null,
        quantity: !QUANTITY.test(quantity) || /^0+(\.0+)?$/.test(quantity),
        unitPrice: unitPriceMinor(line, currency) === null,
    };
}

export function hasIssues(issues: LineIssues): boolean {
    return issues.description || issues.account || issues.quantity || issues.unitPrice;
}

/** Every line complete, and at least one of them. */
export function linesComplete(lines: EditorLine[], currency: string): boolean {
    return lines.length > 0 && lines.every((line) => !hasIssues(lineIssues(line, currency)));
}

/** The lines through the shared calculator, using the rates on offer. */
export function calculateLines(lines: EditorLine[], currency: string, taxRates: TaxOption[], discount: bigint): Calculation {
    const rates = new Map(taxRates.map((rate) => [rate.id, rate.rate]));
    const input: CalculatorLine[] = lines.map((line) => ({
        quantity: line.quantity.trim(),
        unitPrice: unitPriceMinor(line, currency) ?? 0n,
        taxRateId: line.taxRateId,
        taxRate: line.taxRateId === null ? null : (rates.get(line.taxRateId) ?? '0'),
    }));

    return calculate(input, discount);
}

/** Lines for the API. Call only when linesComplete() holds. */
export function toPayloadLines(lines: EditorLine[], currency: string): LinePayload[] {
    return lines.map((line) => ({
        description: line.description.trim(),
        quantity: line.quantity.trim(),
        // Below MAX_AMOUNT (10^15), so exact as a number.
        unit_price: Number(unitPriceMinor(line, currency) ?? 0n),
        account_id: line.accountId ?? 0,
        tax_rate_id: line.taxRateId,
    }));
}

/** A discount as typed: empty is zero; null when it is not an amount. */
export function parseDiscount(text: string, currency: string): bigint | null {
    const parsed = parseAmount(text, currency);

    return parsed.kind === 'empty' ? 0n : parsed.kind === 'amount' ? parsed.minor : null;
}
