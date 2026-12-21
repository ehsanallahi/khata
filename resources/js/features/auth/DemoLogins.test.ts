import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import DemoLogins from './DemoLogins.vue';

/*
 * The public demo lists its logins on the sign-in page, and only there: the
 * server adds <meta name="khata-demo"> when KHATA_DEMO is on.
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

afterEach(() => setDemo(false));

describe('DemoLogins', () => {
    it('renders nothing outside the demo', () => {
        const wrapper = mount(DemoLogins);

        expect(wrapper.find('section').exists()).toBe(false);
    });

    it('lists the three demo users and picks one', async () => {
        setDemo(true);
        const wrapper = mount(DemoLogins);

        const buttons = wrapper.findAll('button');
        expect(buttons).toHaveLength(3);
        expect(wrapper.text()).toContain('viewer@khata.test');
        expect(wrapper.text()).toContain('owner@khata.test');

        await wrapper.get('button').trigger('click');
        expect(wrapper.emitted('pick')).toEqual([['viewer@khata.test']]);
    });

    it('disables the buttons while signing in', () => {
        setDemo(true);
        const wrapper = mount(DemoLogins, { props: { disabled: true } });

        expect(wrapper.findAll('button').every((b) => b.attributes('disabled') !== undefined)).toBe(true);
    });
});
