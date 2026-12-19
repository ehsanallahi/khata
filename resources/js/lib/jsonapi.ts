/**
 * The JSON:API document shapes the API returns (SRS §7).
 */

export interface ResourceObject<TType extends string, TAttributes> {
    type: TType;
    id: string;
    attributes: TAttributes;
}

export interface Document<TResource> {
    data: TResource;
}

/** Laravel's length-aware pagination metadata. */
export interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface CollectionDocument<TResource, TMeta = object> {
    data: TResource[];
    meta: TMeta;
}

export type PaginatedDocument<TResource, TMeta = object> = CollectionDocument<TResource, PaginationMeta & TMeta>;

/**
 * A query string from filters, leaving out empty values.
 */
export function queryString(params: Record<string, string | number | boolean | null | undefined>): string {
    const search = new URLSearchParams();

    for (const [key, value] of Object.entries(params)) {
        if (value !== null && value !== undefined && value !== '') {
            search.set(key, String(value));
        }
    }

    const text = search.toString();

    return text === '' ? '' : `?${text}`;
}

/** A resource as a plain record with a numeric id. */
export function toRecord<A extends object>(resource: { id: string; attributes: A }): A & { id: number } {
    return { ...resource.attributes, id: Number(resource.id) };
}
