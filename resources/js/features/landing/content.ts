import type { MessageKey } from '@/i18n/en';

/** Where the code lives; the landing page links to it. */
export const REPOSITORY_URL = 'https://github.com/ehsanallahi/khata';

export interface Item {
    title: MessageKey;
    body: MessageKey;
}

export const INVARIANTS: Item[] = [
    { title: 'landing.rules.balance.title', body: 'landing.rules.balance.body' },
    { title: 'landing.rules.immutable.title', body: 'landing.rules.immutable.body' },
    { title: 'landing.rules.periods.title', body: 'landing.rules.periods.body' },
    { title: 'landing.rules.tenants.title', body: 'landing.rules.tenants.body' },
];

export const FEATURES: (Item & { icon: keyof typeof ICONS })[] = [
    { icon: 'document', title: 'landing.features.documents.title', body: 'landing.features.documents.body' },
    { icon: 'currency', title: 'landing.features.currency.title', body: 'landing.features.currency.body' },
    { icon: 'bank', title: 'landing.features.banking.title', body: 'landing.features.banking.body' },
    { icon: 'chart', title: 'landing.features.reports.title', body: 'landing.features.reports.body' },
    { icon: 'lock', title: 'landing.features.periods.title', body: 'landing.features.periods.body' },
    { icon: 'users', title: 'landing.features.roles.title', body: 'landing.features.roles.body' },
];

/** 24x24 outline icon paths (stroke, no fill). */
export const ICONS = {
    document: 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6',
    currency: 'M4 7h11M4 7l3-3M4 7l3 3M20 17H9m11 0-3-3m3 3-3 3',
    bank: 'M3 10 12 4l9 6M5 10v8m4-8v8m6-8v8m4-8v8M3 20h18',
    chart: 'M4 20V10m6 10V4m6 16v-7m4 7H2',
    lock: 'M7 11V8a5 5 0 0 1 10 0v3M5 11h14v10H5zM12 15v2',
    users: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M17 3.5a4 4 0 0 1 0 7M22 21a7 7 0 0 0-4-6.3',
} as const;

export const STACK: { group: MessageKey; items: string[] }[] = [
    { group: 'landing.stack.backend', items: ['PHP 8.3', 'Laravel 13', 'Sanctum', 'PostgreSQL 16'] },
    { group: 'landing.stack.frontend', items: ['Vue 3', 'TypeScript', 'Pinia', 'Tailwind CSS 4', 'Vite'] },
    { group: 'landing.stack.quality', items: ['Pest', 'Vitest', 'PHPStan level 8', 'GitHub Actions'] },
];
