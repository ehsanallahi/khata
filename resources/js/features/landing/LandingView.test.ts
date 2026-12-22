import { mount, RouterLinkStub } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { useSessionStore } from '@/features/auth/store';
import LandingView from './LandingView.vue';

/*
 * The landing page's main button depends on who is looking: a signed-in user
 * goes back to their books, a demo visitor to the one-click demo logins, and
 * anyone else to plain sign-in.
 */

function setDemo(on: boolean): void {
    document.head.querySelector('meta[name="khata-demo"]')?.remove();
    if (on) {
        const meta = document.createElement('meta');
        meta.name = 'khata-demo';
        meta.content = '1';
        document.head.append(meta);
    }
}

function primaryLink(wrapper: ReturnType<typeof mount>) {
    // The header button is the last link in the nav.
    const links = wrapper.get('header').findAllComponents(RouterLinkStub);
    const link = links[links.length - 1];
    if (link === undefined) {
        throw new Error('no header link');
    }
    return { to: link.props('to'), text: link.text() };
}

function render() {
    return mount(LandingView, { global: { stubs: { RouterLink: RouterLinkStub } } });
}

beforeEach(() => setActivePinia(createPinia()));
afterEach(() => setDemo(false));

describe('LandingView', () => {
    it('sends signed-out visitors to sign-in outside the demo', () => {
        expect(primaryLink(render())).toEqual({ to: '/login', text: 'Sign in' });
    });

    it('offers the live demo when the server runs as the demo', () => {
        setDemo(true);

        expect(primaryLink(render())).toEqual({ to: '/login', text: 'Try the live demo' });
    });

    it('takes a signed-in user back to their books', () => {
        useSessionStore().user = { id: '1', name: 'Ada', email: 'ada@example.test', active_tenant_id: null, tenants: [] };

        expect(primaryLink(render()).to).toBe('/');
    });

    it('shows the four ledger guarantees', () => {
        expect(render().findAll('#principle ol > li')).toHaveLength(4);
    });
});
