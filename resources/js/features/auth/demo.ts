import type { MessageKey } from '@/i18n/en';

/** The demo company's users, created by DemoDataset; all use this password. */
export const DEMO_PASSWORD = 'password';

export const DEMO_LOGINS: ReadonlyArray<{ email: string; label: MessageKey }> = [
    { email: 'viewer@khata.test', label: 'auth.demo.viewer' },
    { email: 'accountant@khata.test', label: 'auth.demo.accountant' },
    { email: 'owner@khata.test', label: 'auth.demo.owner' },
];

/** The server marks the page when it runs as the public demo (KHATA_DEMO). */
export function isDemo(): boolean {
    return document.querySelector('meta[name="khata-demo"]')?.getAttribute('content') === '1';
}
