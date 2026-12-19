import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { defineComponent, h, ref } from 'vue';
import LineItemsGrid from './LineItemsGrid.vue';
import { blankLine, type EditorLine } from './lines';

/*
 * The line grid's keyboard contract (SRS §8 invoice editor): Enter adds a
 * line below that inherits the account and tax of the line above, Ctrl+Delete
 * removes a line, and the last line is cleared rather than removed.
 */

const accounts = [
    { id: 7, label: '4100 · Sales', search: '4100 sales' },
    { id: 8, label: '4200 · Services', search: '4200 services' },
];
const taxRates = [{ id: 3, name: 'GST', rate: '17.5' }];

function mountGrid(initial: EditorLine[]) {
    const lines = ref<EditorLine[]>(initial);
    const wrapper = mount(
        defineComponent({
            setup: () => () =>
                h(LineItemsGrid, {
                    modelValue: lines.value,
                    'onUpdate:modelValue': (value: EditorLine[]) => (lines.value = value),
                    currency: 'USD',
                    accounts,
                    taxRates,
                    amounts: lines.value.map(() => 0n),
                    accountLabel: 'Income account',
                }),
        }),
        { attachTo: document.body },
    );

    return { wrapper, lines };
}

const descriptions = (wrapper: ReturnType<typeof mountGrid>['wrapper']) => wrapper.findAll('input[data-cell="description"]');

describe('LineItemsGrid', () => {
    it('adds a line on Enter that copies the account and tax of the line above, and focuses it', async () => {
        const first = { ...blankLine({ accountId: 7, taxRateId: 3 }), description: 'Consulting', unitPrice: '250' };
        const { wrapper, lines } = mountGrid([first]);

        await descriptions(wrapper)[0]?.trigger('keydown', { key: 'Enter' });
        await wrapper.vm.$nextTick();

        expect(lines.value).toHaveLength(2);
        expect(lines.value[1]).toMatchObject({ description: '', accountId: 7, taxRateId: 3, quantity: '1', unitPrice: '' });
        expect(lines.value[1]?.key).not.toBe(first.key);
        expect(document.activeElement).toBe(descriptions(wrapper)[1]?.element);
        wrapper.unmount();
    });

    it('does not add a line on Shift+Enter', async () => {
        const { wrapper, lines } = mountGrid([blankLine()]);

        await descriptions(wrapper)[0]?.trigger('keydown', { key: 'Enter', shiftKey: true });

        expect(lines.value).toHaveLength(1);
        wrapper.unmount();
    });

    it('removes the current line on Ctrl+Delete and keeps the others in order', async () => {
        const a = { ...blankLine(), description: 'A' };
        const b = { ...blankLine(), description: 'B' };
        const c = { ...blankLine(), description: 'C' };
        const { wrapper, lines } = mountGrid([a, b, c]);

        await descriptions(wrapper)[1]?.trigger('keydown', { key: 'Delete', ctrlKey: true });

        expect(lines.value.map((line) => line.description)).toEqual(['A', 'C']);
        wrapper.unmount();
    });

    it('clears the last remaining line instead of removing it', async () => {
        const { wrapper, lines } = mountGrid([{ ...blankLine({ accountId: 8 }), description: 'Only', unitPrice: '10' }]);

        await descriptions(wrapper)[0]?.trigger('keydown', { key: 'Delete', ctrlKey: true });

        expect(lines.value).toHaveLength(1);
        expect(lines.value[0]).toMatchObject({ description: '', accountId: null, unitPrice: '' });
        wrapper.unmount();
    });

    it('emits typed descriptions without mutating its props', async () => {
        const line = blankLine();
        const { wrapper, lines } = mountGrid([line]);

        await descriptions(wrapper)[0]?.setValue('Hosting');

        expect(lines.value[0]?.description).toBe('Hosting');
        expect(line.description).toBe('');
        wrapper.unmount();
    });
});
