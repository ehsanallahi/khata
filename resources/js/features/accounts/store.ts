import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import type { WriteOptions } from '@/lib/api';
import type { ComboboxOption } from '@/ui/combobox';
import { accountsApi } from './api';
import type { Account, AccountChanges, AccountInput } from './types';

/**
 * The chart of accounts. Every write reloads the tree: balances, derived
 * postability and roll-ups are the server's to compute, never patched in
 * place here.
 */
export const useAccountsStore = defineStore('accounts', () => {
    const tree = ref<Account[]>([]);
    const asOf = ref<string | null>(null);
    const loaded = ref(false);
    const loading = ref(false);

    /** Depth-first, parents before children. */
    const flat = computed<Account[]>(() => {
        const out: Account[] = [];
        const walk = (accounts: Account[]): void => {
            for (const account of accounts) {
                out.push(account);
                walk(account.children);
            }
        };
        walk(tree.value);

        return out;
    });

    const byId = computed(() => new Map(flat.value.map((account) => [account.id, account])));

    function option(account: Account): ComboboxOption {
        return {
            id: account.id,
            label: `${account.code} · ${account.name}`,
            hint: account.type,
            search: `${account.code} ${account.name}`.toLowerCase(),
        };
    }

    /** FR-1.2: archived accounts are hidden from pickers; headers never offered. */
    const postingOptions = computed<ComboboxOption[]>(() =>
        flat.value.filter((account) => account.postable && !account.is_archived).map(option),
    );

    const allOptions = computed<ComboboxOption[]>(() => flat.value.map(option));

    async function load(date: string | null = asOf.value): Promise<void> {
        loading.value = true;
        try {
            const result = await accountsApi.tree(date);
            tree.value = result.accounts;
            asOf.value = date;
            loaded.value = true;
        } finally {
            loading.value = false;
        }
    }

    async function ensureLoaded(): Promise<void> {
        if (!loaded.value) {
            await load(null);
        }
    }

    async function create(input: AccountInput, options?: WriteOptions): Promise<Account> {
        const account = await accountsApi.create(input, options);
        await load();

        return account;
    }

    async function update(id: number, changes: AccountChanges, options?: WriteOptions): Promise<Account> {
        const account = await accountsApi.update(id, changes, options);
        await load();

        return account;
    }

    async function remove(id: number, options?: WriteOptions): Promise<void> {
        await accountsApi.remove(id, options);
        await load();
    }

    return { tree, asOf, loaded, loading, flat, byId, postingOptions, allOptions, load, ensureLoaded, create, update, remove };
});
