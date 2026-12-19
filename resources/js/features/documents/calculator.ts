/**
 * Document totals in the browser, mirroring App\Documents\Calculator exactly
 * so the editor's live totals are the totals the server will post
 * (FR-3.1, FR-3.2). All arithmetic is bigint minor units; quantities and tax
 * rates stay decimal strings. Never a float.
 *
 *  1. Line total = quantity × unit price, rounded half up.
 *  2. The document discount comes off before tax, split across lines in
 *     proportion to their totals (largest remainder, ties to the earlier line).
 *  3. Tax is worked out once per tax rate on the discounted total of that
 *     rate's lines, rounded half up, then split back across those lines.
 */

export interface CalculatorLine {
    /** Decimal string, e.g. "2.5". */
    quantity: string;
    unitPrice: bigint;
    taxRateId: number | null;
    /** Percentage as a decimal string, e.g. "17.5". */
    taxRate: string | null;
}

export interface CalculatedLine {
    lineTotal: bigint;
    discount: bigint;
    tax: bigint;
}

export interface TaxGroup {
    taxRateId: number;
    rate: string;
    taxable: bigint;
    tax: bigint;
}

export interface Calculation {
    lines: CalculatedLine[];
    subtotal: bigint;
    discount: bigint;
    tax: bigint;
    total: bigint;
    taxGroups: TaxGroup[];
    /** The discount is more than the subtotal: the server refuses it (invalid_discount). */
    discountInvalid: boolean;
}

const DECIMAL = /^(\d+)(?:\.(\d+))?$/;

/** A non-negative decimal string as mantissa × 10^-scale, or null. */
export function parseDecimal(text: string): { mantissa: bigint; scale: number } | null {
    const match = DECIMAL.exec(text.trim());
    if (match === null) {
        return null;
    }
    const fraction = match[2] ?? '';

    return { mantissa: BigInt((match[1] ?? '0') + fraction), scale: fraction.length };
}

/** amount × factor, rounded half up (away from zero on .5), like Decimal::roundHalfUp. */
export function multiplyHalfUp(amount: bigint, factor: { mantissa: bigint; scale: number }): bigint {
    const negative = amount < 0n;
    const product = (negative ? -amount : amount) * factor.mantissa;
    const divisor = 10n ** BigInt(factor.scale);
    const rounded = (product * 2n + divisor) / (divisor * 2n);

    return negative ? -rounded : rounded;
}

/**
 * Split amount across weights exactly, like Money::allocate: floor shares,
 * then one minor unit each to the largest remainders, ties to the earlier.
 * All-zero weights carry nothing.
 */
export function allocate(amount: bigint, weights: bigint[]): bigint[] {
    const total = weights.reduce((sum, weight) => sum + weight, 0n);
    if (amount === 0n || total === 0n) {
        return weights.map(() => 0n);
    }

    const negative = amount < 0n;
    const magnitude = negative ? -amount : amount;
    const shares = weights.map((weight) => (magnitude * weight) / total);
    const remainders = weights.map((weight) => (magnitude * weight) % total);
    let leftover = magnitude - shares.reduce((sum, share) => sum + share, 0n);

    const order = weights.map((_, index) => index);
    order.sort((a, b) => {
        const left = remainders[a] ?? 0n;
        const right = remainders[b] ?? 0n;

        return left === right ? a - b : left > right ? -1 : 1;
    });

    for (const index of order) {
        if (leftover === 0n) {
            break;
        }
        shares[index] = (shares[index] ?? 0n) + 1n;
        leftover--;
    }

    return negative ? shares.map((share) => -share) : shares;
}

/** A line's total, or zero while its quantity is not a number yet. */
export function lineTotal(line: Pick<CalculatorLine, 'quantity' | 'unitPrice'>): bigint {
    const quantity = parseDecimal(line.quantity);

    return quantity === null ? 0n : multiplyHalfUp(line.unitPrice, quantity);
}

export function calculate(lines: CalculatorLine[], discount: bigint = 0n): Calculation {
    const totals = lines.map(lineTotal);
    const subtotal = totals.reduce((sum, total) => sum + total, 0n);
    const discountInvalid = discount < 0n || discount > subtotal;
    // Preview with no discount while it is invalid; the form shows the error.
    const applied = discountInvalid ? 0n : discount;

    const discounts = allocate(applied, totals);
    const nets = totals.map((total, index) => total - (discounts[index] ?? 0n));
    const taxes = lines.map(() => 0n);
    const taxGroups: TaxGroup[] = [];

    const groups = new Map<number, number[]>();
    lines.forEach((line, index) => {
        if (line.taxRateId !== null) {
            groups.set(line.taxRateId, [...(groups.get(line.taxRateId) ?? []), index]);
        }
    });

    for (const [taxRateId, indexes] of groups) {
        const rate = lines[indexes[0] ?? 0]?.taxRate ?? '0';
        const parsed = parseDecimal(rate) ?? { mantissa: 0n, scale: 0 };
        const groupNets = indexes.map((index) => nets[index] ?? 0n);
        const taxable = groupNets.reduce((sum, net) => sum + net, 0n);
        // rate / 100: two more places of scale.
        const tax = multiplyHalfUp(taxable, { mantissa: parsed.mantissa, scale: parsed.scale + 2 });

        allocate(tax, groupNets).forEach((share, position) => {
            taxes[indexes[position] ?? 0] = share;
        });
        taxGroups.push({ taxRateId, rate, taxable, tax });
    }

    const tax = taxes.reduce((sum, share) => sum + share, 0n);

    return {
        lines: lines.map((_, index) => ({ lineTotal: totals[index] ?? 0n, discount: discounts[index] ?? 0n, tax: taxes[index] ?? 0n })),
        subtotal,
        discount: applied,
        tax,
        total: subtotal - applied + tax,
        taxGroups,
        discountInvalid,
    };
}
