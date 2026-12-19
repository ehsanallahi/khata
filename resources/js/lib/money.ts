/**
 * Money on the client (SRS §2, §7). Amounts are integer minor units, held
 * as bigint while doing arithmetic so a sum can never lose a cent. No
 * function here ever turns money into a JavaScript number with a fraction.
 */

/** Serialised Money from the API. */
export interface Money {
    amount: number;
    currency: string;
    formatted: string;
}

/** The largest line amount the API accepts, in minor units. */
export const MAX_AMOUNT = 999_999_999_999_999n;

// Mirrors RaviStack\Ledger\Money\Currency. Intl's own digit table differs for
// a few codes (ISK, UGX), and the server's table is the one amounts use.
const EXPONENTS: Record<string, number> = {
    BIF: 0, CLP: 0, DJF: 0, GNF: 0, ISK: 0, JPY: 0, KMF: 0, KRW: 0, PYG: 0, RWF: 0, UGX: 0, UYI: 0,
    VND: 0, VUV: 0, XAF: 0, XOF: 0, XPF: 0,
    BHD: 3, IQD: 3, JOD: 3, KWD: 3, LYD: 3, OMR: 3, TND: 3,
};

export function exponentOf(currency: string): number {
    return EXPONENTS[currency] ?? 2;
}

const LOCALE = 'en';
const formatters = new Map<string, Intl.NumberFormat>();

function currencyFormatter(currency: string): Intl.NumberFormat {
    let formatter = formatters.get(currency);
    if (formatter === undefined) {
        formatter = new Intl.NumberFormat(LOCALE, {
            style: 'currency',
            currency,
            minimumFractionDigits: 0,
            maximumFractionDigits: 0,
        });
        formatters.set(currency, formatter);
    }

    return formatter;
}

const decimalSeparator =
    new Intl.NumberFormat(LOCALE).formatToParts(1.5).find((part) => part.type === 'decimal')?.value ?? '.';

/**
 * Format minor units as currency, exactly. Intl formats the whole-unit part
 * (as a bigint, so grouping and the symbol follow the locale) and the
 * fraction digits are appended as a string.
 */
export function formatMoney(amount: bigint | number, currency: string): string {
    const minor = BigInt(amount);
    const exponent = exponentOf(currency);
    const negative = minor < 0n;
    const absolute = negative ? -minor : minor;
    const scale = 10n ** BigInt(exponent);
    const whole = absolute / scale;
    const fraction = (absolute % scale).toString().padStart(exponent, '0');

    const formatter = currencyFormatter(currency);
    const digits = formatter
        .formatToParts(whole)
        .filter((part) => part.type === 'integer' || part.type === 'group')
        .map((part) => part.value)
        .join('');

    // The locale's pattern for a negative or positive amount, with our digits
    // in place of the integer. Keeps "-$0.50" negative, which formatting the
    // whole part alone (0) would lose.
    return formatter
        .formatToParts(negative ? -1 : 1)
        .map((part) => (part.type === 'integer' ? digits + (exponent > 0 ? decimalSeparator + fraction : '') : part.value))
        .join('');
}

export type ParsedAmount = { kind: 'empty' } | { kind: 'invalid' } | { kind: 'amount'; minor: bigint };

const PLAIN = /^(\d+)?(?:\.(\d*))?$/;
const GROUPED = /^(\d{1,3}(?:,\d{3})+)(?:\.(\d*))?$/;

/**
 * Parse what a user typed into an amount cell: "1234.5", "1,234.50", ".75".
 * Refuses negatives, more decimals than the currency has, and amounts over
 * the API's limit. Whitespace around the number is ignored.
 */
export function parseAmount(input: string, currency: string): ParsedAmount {
    const text = input.trim();
    if (text === '') {
        return { kind: 'empty' };
    }

    const match = GROUPED.exec(text) ?? PLAIN.exec(text);
    if (match === null || (match[1] === undefined && (match[2] ?? '') === '')) {
        return { kind: 'invalid' };
    }

    const exponent = exponentOf(currency);
    const whole = (match[1] ?? '0').replaceAll(',', '');
    const fraction = match[2] ?? '';

    if (fraction.length > exponent) {
        return { kind: 'invalid' };
    }

    const minor = BigInt(whole) * 10n ** BigInt(exponent) + BigInt(fraction.padEnd(exponent, '0') || '0');

    return minor > MAX_AMOUNT ? { kind: 'invalid' } : { kind: 'amount', minor };
}

/**
 * Minor units as an editable plain decimal: 123450 USD → "1234.50".
 */
export function toInput(amount: bigint | number, currency: string): string {
    const minor = BigInt(amount);
    const exponent = exponentOf(currency);
    if (exponent === 0) {
        return minor.toString();
    }

    const digits = (minor < 0n ? -minor : minor).toString().padStart(exponent + 1, '0');
    const sign = minor < 0n ? '-' : '';

    return `${sign}${digits.slice(0, -exponent)}.${digits.slice(-exponent)}`;
}
