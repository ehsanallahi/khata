/**
 * Dates at the presentation edge (SRS §2): the API speaks UTC timestamps and
 * plain Y-m-d dates; the tenant's timezone is applied only here.
 */

/** Today's date (Y-m-d) in the given IANA timezone. */
export function todayIn(timeZone: string, now: Date = new Date()): string {
    // en-CA formats as YYYY-MM-DD.
    return new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
}

/** A plain Y-m-d date for display, e.g. "15 Jul 2026". No timezone shift. */
export function formatDate(ymd: string): string {
    const [year, month, day] = ymd.split('-').map(Number);
    if (year === undefined || month === undefined || day === undefined) {
        return ymd;
    }

    return new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(
        new Date(Date.UTC(year, month - 1, day)),
    );
}

/** A UTC timestamp shown in the tenant's timezone. */
export function formatDateTime(iso: string, timeZone: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        timeZone,
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
}

/** "Jul 2026" for a period starting on the given Y-m-d. */
export function formatMonth(ymd: string): string {
    const [year, month] = ymd.split('-').map(Number);
    if (year === undefined || month === undefined) {
        return ymd;
    }

    return new Intl.DateTimeFormat('en-GB', { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(
        new Date(Date.UTC(year, month - 1, 1)),
    );
}

/** A plain Y-m-d date plus whole days, e.g. for a due date from payment terms. */
export function addDays(ymd: string, days: number): string {
    const [year, month, day] = ymd.split('-').map(Number);
    if (year === undefined || month === undefined || day === undefined || Number.isNaN(year + month + day)) {
        return ymd;
    }

    return new Date(Date.UTC(year, month - 1, day + days)).toISOString().slice(0, 10);
}
