export interface ComboboxOption {
    id: number;
    label: string;
    /** Shown dimmed after the label, e.g. the account type. */
    hint?: string;
    /** Lower-cased text the query is matched against. */
    search: string;
}
