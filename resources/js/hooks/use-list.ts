import { toQuery, type ListFilters } from '@/lib/master-list';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/** Searching, filtering and ordering a list; the choices live in the address. */
export function useListFilters<T extends ListFilters>(url: string, filters: T, noFilters: Partial<T>) {
    const [search, setSearch] = useState(filters.q);
    const [loading, setLoading] = useState(false);
    const wanted = useRef(filters);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => {
        wanted.current = filters;
    }, [filters]);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    const show = (changes: Partial<T>) => {
        wanted.current = { ...wanted.current, page: 1, ...changes };
        router.get(url, toQuery(wanted.current), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    };

    const type = (value: string) => {
        setSearch(value);
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => show({ q: value.trim() } as Partial<T>), 350);
    };

    const clear = () => {
        window.clearTimeout(timer.current);
        setSearch('');
        show(noFilters);
    };

    /** A second click on the same column turns the order around. */
    const sortBy = (key: string, first: 'asc' | 'desc' = 'asc') => {
        const turned = filters.direction === 'asc' ? 'desc' : 'asc';

        show({ sort: key, direction: filters.sort === key ? turned : first } as Partial<T>);
    };

    return { search, loading, show, type, clear, sortBy };
}

async function writeClipboard(text: string): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        const area = document.createElement('textarea');
        area.value = text;
        document.body.appendChild(area);
        area.select();
        const copied = document.execCommand('copy');
        area.remove();

        return copied;
    }
}

/** Puts the filtered rows on the clipboard, ready to paste into Excel. */
export function useCopyRows(url: string, filters: object) {
    const [notice, setNotice] = useState('');
    const [copying, setCopying] = useState(false);

    useEffect(() => setNotice(''), [filters]);

    const copy = async () => {
        setCopying(true);
        setNotice('Copying…');

        try {
            const token = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '';
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': decodeURIComponent(token),
                },
                body: JSON.stringify(toQuery(filters)),
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const data: { header: string[]; rows: string[][]; truncated: boolean } = await response.json();
            const text = [data.header, ...data.rows].map((row) => row.join('\t')).join('\n');
            const rows = `${data.rows.length.toLocaleString('en-US')} ${data.rows.length === 1 ? 'row' : 'rows'}`;

            if (!(await writeClipboard(text))) {
                setNotice('The browser did not allow copying. Try again.');
            } else if (data.truncated) {
                setNotice(`Copied the first ${rows}. Narrow the filters to copy the rest.`);
            } else {
                setNotice(`Copied ${rows}. Paste into Excel.`);
            }
        } catch {
            setNotice('Copying failed. Reload the page and try again.');
        } finally {
            setCopying(false);
        }
    };

    return { notice, copying, copy };
}
