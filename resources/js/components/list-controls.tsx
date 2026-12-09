import { type ListFilters } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { ChevronDown, ChevronUp } from 'lucide-react';
import { type ReactNode } from 'react';

export const listButtonClass =
    'border-vms-line2 inline-flex h-8 cursor-pointer items-center justify-center gap-1.5 rounded-md border bg-white px-3 text-[13px] hover:bg-vms-soft disabled:cursor-default disabled:opacity-40';

const number = (value: number) => value.toLocaleString('en-US');

export function FilterSelect({
    label,
    value,
    onChange,
    children,
}: {
    label: string;
    value: string | number | null;
    onChange: (value: string) => void;
    children: ReactNode;
}) {
    return (
        <select
            aria-label={label}
            value={value ?? ''}
            onChange={(event) => onChange(event.target.value)}
            className={cn(
                'h-8 w-[calc(50%-4px)] rounded-md border bg-white px-2 text-[13px] sm:w-auto sm:max-w-56',
                value === null ? 'border-vms-line2' : 'border-vms-slate font-semibold',
            )}
        >
            {children}
        </select>
    );
}

export interface Column {
    key: string;
    label: ReactNode;
    /** Which way the first click orders the column. */
    first?: 'asc' | 'desc';
    alignRight?: boolean;
}

interface SortHeaderProps {
    column: Column;
    filters: ListFilters;
    onSort: (key: string, first?: 'asc' | 'desc') => void;
}

/** A column heading that orders the list when clicked. */
export function SortHeader({ column, filters, onSort }: SortHeaderProps) {
    const active = filters.sort === column.key;

    return (
        <th
            className={cn('px-2.5 font-semibold whitespace-nowrap', column.alignRight && 'text-right')}
            aria-sort={active ? (filters.direction === 'asc' ? 'ascending' : 'descending') : undefined}
        >
            <button
                type="button"
                onClick={() => onSort(column.key, column.first)}
                className={cn('hover:text-vms-ink inline-flex cursor-pointer items-center gap-1 uppercase', active && 'text-vms-ink')}
            >
                {column.label}
                {active && (filters.direction === 'asc' ? <ChevronUp className="size-3" /> : <ChevronDown className="size-3" />)}
            </button>
        </th>
    );
}

/** First, last and the pages around the current one; null marks a gap. */
function pageNumbers(current: number, last: number): (number | null)[] {
    const wanted = [...new Set([1, current - 1, current, current + 1, last])].filter((page) => page >= 1 && page <= last);

    return wanted.sort((a, b) => a - b).flatMap((page, index) => (index > 0 && page - wanted[index - 1] > 1 ? [null, page] : [page]));
}

interface PagerProps {
    filters: Pick<ListFilters, 'page' | 'per_page'>;
    shown: { total: number; from: number; to: number; lastPage: number };
    onChange: (changes: { page?: number; per_page?: string }) => void;
}

/** Rows per page, which rows are on screen, and the page numbers. */
export function Pager({ filters, shown, onChange }: PagerProps) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-2 p-2.5 text-xs">
            <label className="text-vms-mute flex items-center gap-2">
                Rows per page
                <select
                    value={filters.per_page}
                    onChange={(event) => onChange({ per_page: event.target.value })}
                    className="border-vms-line2 text-vms-ink h-8 rounded-md border bg-white px-2"
                >
                    {['12', '25', '50', '100', 'all'].map((size) => (
                        <option key={size} value={size}>
                            {size === 'all' ? 'All' : size}
                        </option>
                    ))}
                </select>
            </label>
            <span className="text-vms-mute tabular-nums">
                {number(shown.from)}–{number(shown.to)} of {number(shown.total)}
                {filters.per_page === 'all' && shown.to < shown.total && ' · Narrow the filters to see the rest'}
            </span>
            {shown.lastPage > 1 && (
                <nav className="flex gap-1" aria-label="Pages">
                    <button
                        type="button"
                        className={listButtonClass}
                        disabled={filters.page <= 1}
                        onClick={() => onChange({ page: filters.page - 1 })}
                    >
                        Prev
                    </button>
                    {pageNumbers(filters.page, shown.lastPage).map((page, index) =>
                        page === null ? (
                            <span key={`gap-${index}`} className="text-vms-mute self-center px-1">
                                …
                            </span>
                        ) : (
                            <button
                                key={page}
                                type="button"
                                aria-current={page === filters.page ? 'page' : undefined}
                                onClick={() => onChange({ page })}
                                className={cn(
                                    listButtonClass,
                                    'min-w-8 px-2',
                                    page === filters.page && 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white',
                                )}
                            >
                                {page}
                            </button>
                        ),
                    )}
                    <button
                        type="button"
                        className={listButtonClass}
                        disabled={filters.page >= shown.lastPage}
                        onClick={() => onChange({ page: filters.page + 1 })}
                    >
                        Next
                    </button>
                </nav>
            )}
        </div>
    );
}
