import { en, type MessageKey } from './en';

export type { MessageKey };

/**
 * Translate a key, replacing `:name` placeholders.
 */
export function t(key: MessageKey, params: Record<string, string | number> = {}): string {
    return Object.entries(params).reduce<string>(
        (text, [name, value]) => text.replaceAll(`:${name}`, String(value)),
        en[key],
    );
}

export function hasMessage(key: string): key is MessageKey {
    return Object.hasOwn(en, key);
}
