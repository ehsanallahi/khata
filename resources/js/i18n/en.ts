/**
 * English strings. Every user-facing string lives here (SRS §6 Localisation);
 * components never hard-code copy.
 */
export const en = {
    'app.name': 'Khata',

    'auth.title': 'Sign in to Khata',
    'auth.email': 'Email',
    'auth.password': 'Password',
    'auth.remember': 'Keep me signed in',
    'auth.submit': 'Sign in',
    'auth.submitting': 'Signing in…',
    'auth.logout': 'Sign out',

    'shell.navigation': 'Main navigation',
    'shell.tenant': 'Organisation',
    'shell.no_tenant': 'You are not a member of any organisation yet. Ask an owner to invite you.',

    'nav.dashboard': 'Dashboard',

    'dashboard.title': 'Dashboard',
    'dashboard.base_currency': 'Base currency',
    'dashboard.timezone': 'Timezone',
    'dashboard.role': 'Your role',

    'role.owner': 'Owner',
    'role.accountant': 'Accountant',
    'role.viewer': 'Viewer',

    'errors.generic': 'Something went wrong. Please try again.',
    'errors.network': 'Could not reach the server. Check your connection.',
    'errors.unauthenticated': 'Your session has ended. Please sign in again.',
    'errors.forbidden': 'You do not have permission to do that.',
    'errors.not_found': 'That record does not exist or you cannot see it.',
    'errors.session_expired': 'Your session expired. Please try again.',
    'errors.validation': 'Please correct the highlighted fields.',
    'errors.rate_limited': 'Too many attempts. Wait a minute and try again.',
    'errors.server': 'The server had a problem. Please try again shortly.',

    // Domain rule codes from the API (SRS §7). Keyed by `code`, not by message.
    'errors.code.no_active_tenant': 'Select an organisation to continue.',
    'errors.code.not_a_tenant_member': 'You are not a member of that organisation.',
} as const;

export type MessageKey = keyof typeof en;
