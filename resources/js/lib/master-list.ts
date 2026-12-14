/** What every list of people can be filtered and ordered by. */
export interface ListFilters {
    q: string;
    municipality: number | null;
    barangay: number | null;
    purok: string | null;
    visit: string | null;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: string;
    page: number;
}

export interface Filters extends ListFilters {
    level: number | null;
    sector: string | null;
}

/** The list a record was opened from; the name is also its address. */
export type ListSource = 'voters' | 'households' | 'programs';

export interface Level {
    value: number;
    group: string;
    label: string;
    color: string;
    leaning: boolean;
}

const defaults: Record<string, string | number> = { sort: 'name', direction: 'asc', per_page: '25', page: 1, program: 'any' };

/** Only what differs from the defaults goes into the address bar. */
export function toQuery(filters: object): Record<string, string | number> {
    return Object.fromEntries(Object.entries(filters).filter(([key, value]) => value !== null && value !== '' && value !== defaults[key])) as Record<
        string,
        string | number
    >;
}

function withQuery(path: string, query: Record<string, string | number>): string {
    const search = new URLSearchParams(Object.entries(query).map(([key, value]) => [key, String(value)])).toString();

    return search ? `${path}?${search}` : path;
}

export const listUrl = (filters: ListFilters, source: ListSource = 'voters') => withQuery(`/${source}`, toQuery(filters));

/** `at` is the row number in the filtered list, which makes Previous and Next possible. */
export const recordUrl = (uuid: string, filters: ListFilters, at?: number | null, source: ListSource = 'voters') =>
    withQuery(`/${source}/${uuid}`, { ...toQuery(filters), ...(at ? { at } : {}) });

/** The level a voter has, from the list the server sent: values are not positions, as groups can be added and removed. */
export const levelOf = (levels: Level[], value: number | null | undefined): Level | undefined =>
    value === null || value === undefined ? undefined : levels.find((level) => level.value === value);

export const levelColor = (level: Level) => (level.leaning ? `color-mix(in srgb, ${level.color} 55%, white)` : level.color);
