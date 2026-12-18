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
    'errors.code.unbalanced_entry': 'Debits and credits must be equal before this entry can be saved.',
    'errors.code.too_few_lines': 'A journal entry needs at least two lines.',
    'errors.code.invalid_line': 'One of the lines is not valid.',
    'errors.code.invalid_entry': 'The entry is not valid.',
    'errors.code.currency_mismatch': 'The amounts are in different currencies.',
    'errors.code.no_period_for_date': 'No accounting period covers that date. Open the fiscal year first.',
    'errors.code.period_not_open': 'That period is closed. Choose a date in an open period.',
    'errors.code.invalid_period_transition': 'That period cannot change to the requested status.',
    'errors.code.unknown_account': 'One of the accounts no longer exists.',
    'errors.code.account_not_postable': 'Post to a detail account, not a parent account.',
    'errors.code.account_archived': 'One of the accounts is archived.',
    'errors.code.account_currency_mismatch': 'One of the accounts only accepts a different currency.',
    'errors.code.entry_not_found': 'That journal entry does not exist.',
    'errors.code.entry_not_draft': 'Posted entries cannot be changed. Reverse the entry instead.',
    'errors.code.entry_not_posted': 'Only posted entries can be reversed.',
    'errors.code.entry_already_reversed': 'This entry has already been reversed.',
} as const;

export type MessageKey = keyof typeof en;
