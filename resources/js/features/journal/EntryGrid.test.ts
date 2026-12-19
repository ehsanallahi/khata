import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { defineComponent, h, ref } from 'vue';
import EntryGrid from './EntryGrid.vue';
import { emptyLines, type GridLine } from './grid';

/*
 * The grid's keyboard contract (SRS §8): Enter adds a row, debit and credit
 * are exclusive, the footer shows the difference until it reaches zero, and
 * an empty amount cell offers the balancing figure.
 */

const accounts = [
    { id: 1, label: '1120 · Bank', search: '1120 bank' },
    { id: 2, label: '4100 · Sales', search: '4100 sales' },
];

function mountGrid(initial: GridLine[] = emptyLines(2)) {
    const lines = ref<GridLine[]>(initial);
    const wrapper = mount(
        defineComponent({
            setup: () => () =>
                h(EntryGrid, {
                    modelValue: lines.value,
                    'onUpdate:modelValue': (value: GridLine[]) => (lines.value = value),
                    currency: 'USD',
                    accounts,
                }),
        }),
        { attachTo: document.body },
    );

    return { wrapper, lines };
}

const amountInputs = (wrapper: ReturnType<typeof mountGrid>['wrapper'], side: 'debit' | 'credit') =>
    wrapper.findAll(`input[aria-label$="${side}"]`);

describe('EntryGrid', () => {
    it('adds a row below on Enter and moves focus to its account cell', async () => {
        const { wrapper, lines } = mountGrid();

        await amountInputs(wrapper, 'debit')[0]?.trigger('keydown', { key: 'Enter' });
        await new Promise((resolve) => setTimeout(resolve));

        expect(lines.value).toHaveLength(3);
        expect(document.activeElement?.getAttribute('aria-label')).toBe('Line 2 account');
        wrapper.unmount();
    });

    it('clears the credit when a debit is typed on the same line', async () => {
        const { wrapper, lines } = mountGrid();

        await amountInputs(wrapper, 'credit')[0]?.setValue('50');
        await amountInputs(wrapper, 'debit')[0]?.setValue('20');

        expect(lines.value[0]).toMatchObject({ debit: '20', credit: '' });
        wrapper.unmount();
    });

    it('shows the difference until debits equal credits', async () => {
        const { wrapper } = mountGrid();
        const difference = () => wrapper.find('output').text();

        await amountInputs(wrapper, 'debit')[0]?.setValue('100.25');
        expect(difference()).toBe('$100.25');
        expect(wrapper.find('output').classes()).toContain('text-red-700');

        await amountInputs(wrapper, 'credit')[1]?.setValue('100.25');
        expect(difference()).toBe('Balanced');
        wrapper.unmount();
    });

    it('offers the balancing amount in an empty cell on the side that needs it', async () => {
        const { wrapper, lines } = mountGrid();

        await amountInputs(wrapper, 'debit')[0]?.setValue('75.50');
        await amountInputs(wrapper, 'credit')[1]?.trigger('focus');

        expect(lines.value[1]?.credit).toBe('75.50');

        // The side that would worsen the difference is left empty.
        await amountInputs(wrapper, 'debit')[1]?.trigger('focus');
        expect(lines.value[1]?.debit).toBe('');
        wrapper.unmount();
    });

    it('removes a row on Ctrl+Delete but keeps two on screen', async () => {
        const { wrapper, lines } = mountGrid(emptyLines(3));

        await amountInputs(wrapper, 'debit')[2]?.trigger('keydown', { key: 'Delete', ctrlKey: true });
        expect(lines.value).toHaveLength(2);

        await amountInputs(wrapper, 'debit')[1]?.trigger('keydown', { key: 'Delete', ctrlKey: true });
        expect(lines.value).toHaveLength(2);
        wrapper.unmount();
    });

    it('picks an account from the type-ahead list with the keyboard', async () => {
        const { wrapper, lines } = mountGrid();
        const account = wrapper.find('input[aria-label="Line 1 account"]');

        await account.setValue('sal');
        await account.trigger('keydown', { key: 'Enter' });

        expect(lines.value[0]?.accountId).toBe(2);
        // Enter chose an option; it did not also add a row.
        expect(lines.value).toHaveLength(2);
        wrapper.unmount();
    });
});
