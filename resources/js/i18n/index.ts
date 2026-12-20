import { en, type MessageKey } from './en';

export type { MessageKey };

/**
 * Translate a key, replacing `:name` placeholders. Each placeholder is read
 * whole, so `:to` never eats the start of `:total`. One without a value is
 * left as it is.
 */
export function t(key: MessageKey, params: Record<string, string | number> = {}): string {
    return en[key].replace(/:([A-Za-z_][A-Za-z0-9_]*)/g, (placeholder: string, name: string) =>
        Object.hasOwn(params, name) ? String(params[name]) : placeholder,
    );
}

export function hasMessage(key: string): key is MessageKey {
    return Object.hasOwn(en, key);
}
