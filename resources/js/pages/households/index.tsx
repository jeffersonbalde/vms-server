import { FilterSelect, listButtonClass, Pager, SortHeader, type Column } from '@/components/list-controls';
import { useCopyRows, useListFilters } from '@/hooks/use-list';
import VmsLayout from '@/layouts/app/vms-layout';
import { recordUrl, type ListFilters } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { type MouseEvent } from 'react';

interface Household {
    uuid: string;
    household: string;
    main: string;
    isLeader: boolean;
    voters: number;
    /** Voters in each color group in the order they were set, then neutral. */
    counts: number[];
    toVisit: number;
    barangay: string;
    purok: string | null;
    municipality: string;
}

interface Place {
    id: number;
    name: string;
}

interface HouseholdListProps {
    filters: ListFilters;
    groups: { name: string; color: string }[];
    options: { municipalities: Place[]; barangays: Place[]; puroks: string[] };
    summary: { households: number; voters: number; toVisit: number };
    unconnected: number;
    households: { rows: Household[]; total: number; from: number; to: number; lastPage: number };
}

const noFilters: Partial<ListFilters> = { q: '', municipality: null, barangay: null, purok: null, visit: null, page: 1 };

/** The sort key of a group column: the color groups are group-0, group-1 and so on, and neutral comes last. */
const groupKey = (index: number, groups: number) => (index === groups - 1 ? 'neutral' : `group-${index}`);

const number = (value: number) => value.toLocaleString('en-US');

const counted = (value: number, one: string, many: string) => `${number(value)} ${value === 1 ? one : many}`;

export default function HouseholdList({ filters, groups, options, summary, unconnected, households }: HouseholdListProps) {
    const { search, loading, show, type, clear, sortBy } = useListFilters('/households', filters, noFilters);
    const { notice, copying, copy } = useCopyRows('/households/copy', filters);
    const filtered = Boolean(filters.q) || [filters.municipality, filters.barangay, filters.purok, filters.visit].some((value) => value !== null);
    const toNumber = (value: string) => (value === '' ? null : Number(value));
    const columns: Column[] = [
        { key: 'name', label: 'Household' },
        { key: 'main', label: 'Main person' },
        { key: 'voters', label: 'Voters', first: 'desc', alignRight: true },
        ...groups.map(
            (group, index): Column => ({
                key: groupKey(index, groups.length),
                label: (
                    <>
                        <i className="size-2.5 shrink-0 rounded-[2px]" style={{ background: group.color }} />
                        {group.name}
                    </>
                ),
                first: 'desc',
                alignRight: true,
            }),
        ),
        { key: 'visit', label: 'To visit', first: 'desc' },
        { key: 'barangay', label: 'Barangay' },
        { key: 'purok', label: 'Purok' },
        { key: 'municipality', label: 'Municipality' },
    ];

    const open = (event: MouseEvent, household: Household, at: number) => {
        // The name is a real link, and selecting text should not leave the page.
        if (!(event.target as HTMLElement).closest('a') && !window.getSelection()?.toString()) {
            router.get(recordUrl(household.uuid, filters, at, 'households'));
        }
    };

    return (
        <VmsLayout>
            <Head title="Household" />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 className="text-lg font-bold">Household</h1>
                    <p className="text-vms-mute text-xs">One row per household. Click a row to see its members.</p>
                </div>
                <div className="flex items-center gap-3">
                    <span role="status" className="text-vms-mute text-xs">
                        {notice}
                    </span>
                    <button type="button" className={listButtonClass} onClick={copy} disabled={copying || households.total === 0}>
                        <Copy className="size-3.5" />
                        Copy to Excel
                    </button>
                </div>
            </div>

            <div className="border-vms-line mt-3 overflow-hidden rounded-lg border bg-white">
                <div className="flex flex-wrap items-center gap-2 p-2.5">
                    <input
                        type="search"
                        value={search}
                        onChange={(event) => type(event.target.value)}
                        placeholder="Search any member's name"
                        aria-label="Search any member's name"
                        maxLength={100}
                        className="border-vms-line2 h-8 w-full rounded-md border px-2.5 text-[13px] sm:w-56"
                    />
                    <FilterSelect
                        label="Municipality"
                        value={filters.municipality}
                        onChange={(value) => show({ municipality: toNumber(value), barangay: null, purok: null })}
                    >
                        <option value="">All municipalities</option>
                        {options.municipalities.map((place) => (
                            <option key={place.id} value={place.id}>
                                {place.name}
                            </option>
                        ))}
                    </FilterSelect>
                    <FilterSelect label="Barangay" value={filters.barangay} onChange={(value) => show({ barangay: toNumber(value), purok: null })}>
                        <option value="">All barangays</option>
                        {options.barangays.map((place) => (
                            <option key={place.id} value={place.id}>
                                {place.name}
                            </option>
                        ))}
                    </FilterSelect>
                    <FilterSelect label="Purok" value={filters.purok} onChange={(value) => show({ purok: value || null })}>
                        <option value="">All puroks</option>
                        {options.puroks.map((purok) => (
                            <option key={purok} value={purok}>
                                Purok {purok}
                            </option>
                        ))}
                    </FilterSelect>
                    <FilterSelect label="Visit status" value={filters.visit} onChange={(value) => show({ visit: value === '' ? null : value })}>
                        <option value="">Any visit status</option>
                        <option value="1">Has voters to visit</option>
                        <option value="0">All visited</option>
                    </FilterSelect>
                </div>

                <div className="text-vms-mute flex flex-wrap items-center gap-x-3 gap-y-1 px-2.5 pb-2 text-xs">
                    <span>
                        {counted(summary.households, 'household', 'households')}
                        {filtered && ' found'}
                    </span>
                    <span>
                        {counted(summary.voters, 'voter', 'voters')} · {number(summary.toVisit)} not yet visited
                    </span>
                    {filtered && (
                        <button type="button" onClick={clear} className="text-vms-ink cursor-pointer font-semibold underline">
                            Clear filters
                        </button>
                    )}
                </div>

                <div className={cn('overflow-x-auto transition-opacity', loading && 'opacity-50')} aria-busy={loading}>
                    <table className="w-full border-collapse text-[13px]">
                        <thead>
                            <tr className="border-vms-slate text-vms-mute h-[30px] border-b-2 text-left text-[11px] uppercase">
                                <th className="w-10 px-2.5 text-right font-semibold">#</th>
                                {columns.map((column) => (
                                    <SortHeader key={column.key} column={column} filters={filters} onSort={sortBy} />
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {households.rows.map((household, index) => {
                                const at = households.from + index;

                                return (
                                    <tr
                                        key={household.uuid}
                                        onClick={(event) => open(event, household, at)}
                                        className="border-vms-line hover:bg-vms-soft h-7 cursor-pointer border-b whitespace-nowrap"
                                    >
                                        <td className="text-vms-mute px-2.5 text-right tabular-nums">{at}</td>
                                        <td className="px-2.5 font-semibold">
                                            <Link href={recordUrl(household.uuid, filters, at, 'households')} className="hover:underline">
                                                {household.household}
                                            </Link>
                                        </td>
                                        <td className="px-2.5">
                                            {household.main}
                                            {household.isLeader && (
                                                <span className="border-vms-line2 text-vms-mute ml-1.5 rounded border px-1 text-[10.5px] font-semibold">
                                                    Leader
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-2.5 text-right font-semibold tabular-nums">{number(household.voters)}</td>
                                        {household.counts.map((count, group) => (
                                            <td key={group} className={cn('px-2.5 text-right tabular-nums', count === 0 && 'text-vms-mute')}>
                                                {number(count)}
                                            </td>
                                        ))}
                                        <td className="px-2.5 tabular-nums">
                                            {household.toVisit > 0 ? (
                                                <b>{number(household.toVisit)}</b>
                                            ) : household.voters > 0 ? (
                                                <span className="text-vms-ok">✓ All visited</span>
                                            ) : (
                                                <span className="text-vms-mute">—</span>
                                            )}
                                        </td>
                                        <td className="px-2.5">{household.barangay}</td>
                                        <td className="px-2.5 tabular-nums">{household.purok ?? '—'}</td>
                                        <td className="px-2.5">{household.municipality}</td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {households.total === 0 && (
                    <div className="text-vms-mute p-8 text-center text-[13px]">
                        {filtered ? (
                            <>
                                No household matches these filters.{' '}
                                <button type="button" onClick={clear} className="text-vms-ink cursor-pointer font-semibold underline">
                                    Clear all filters
                                </button>
                            </>
                        ) : (
                            'No households yet.'
                        )}
                    </div>
                )}

                {households.total > 0 && <Pager filters={filters} shown={households} onChange={show} />}
            </div>

            {unconnected > 0 && (
                <p className="text-vms-mute mt-2.5 text-xs">
                    {counted(unconnected, 'voter is', 'voters are')} not connected to any household yet. To connect one, open the record in the{' '}
                    <Link href="/voters" className="text-vms-ink font-semibold underline">
                        Master List
                    </Link>{' '}
                    and press Edit.
                </p>
            )}
        </VmsLayout>
    );
}
