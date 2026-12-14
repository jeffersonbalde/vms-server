import { FilterSelect, listButtonClass, Pager, SortHeader } from '@/components/list-controls';
import { useCopyRows, useListFilters } from '@/hooks/use-list';
import VmsLayout from '@/layouts/app/vms-layout';
import { levelColor, levelOf, recordUrl, type Filters, type Level } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { type MouseEvent } from 'react';

interface Voter {
    id: number;
    uuid: string;
    name: string;
    contact: string | null;
    age: number | null;
    barangay: string;
    municipality: string;
    affiliation: number | null;
    isVoter: boolean;
    status: string | null;
    visited: boolean;
    sectors: string[];
}

interface Place {
    id: number;
    name: string;
}

interface MasterListProps {
    filters: Filters;
    levels: Level[];
    counts: { all: number; levels: Record<number, number> };
    options: { municipalities: Place[]; barangays: Place[]; puroks: string[] };
    voters: { rows: Voter[]; total: number; from: number; to: number; lastPage: number };
    sectors: { value: string; label: string }[];
}

const columns = [
    { key: 'name', label: 'Name' },
    { key: 'contact', label: 'Phone' },
    { key: 'age', label: 'Age' },
    { key: 'barangay', label: 'Barangay' },
    { key: 'municipality', label: 'Municipality' },
    { key: 'affiliation', label: 'Affiliation' },
    { key: 'visit', label: 'Monitoring' },
];

const noFilters: Partial<Filters> = { q: '', municipality: null, barangay: null, purok: null, visit: null, sector: null, level: null, page: 1 };

const number = (value: number) => value.toLocaleString('en-US');

export default function MasterList({ filters, levels, counts, options, voters, sectors }: MasterListProps) {
    const { search, loading, show, type, clear, sortBy } = useListFilters('/voters', filters, noFilters);
    const { notice, copying, copy } = useCopyRows('/voters/copy', filters);

    const open = (event: MouseEvent, voter: Voter, at: number) => {
        // The name is a real link, and selecting text should not leave the page.
        if (!(event.target as HTMLElement).closest('a') && !window.getSelection()?.toString()) {
            router.get(recordUrl(voter.uuid, filters, at));
        }
    };

    const filtered =
        Boolean(filters.q) ||
        [filters.municipality, filters.barangay, filters.purok, filters.visit, filters.sector, filters.level].some((v) => v !== null);
    const strip = [
        { value: null as number | null, label: 'All voters', total: counts.all, color: null as string | null },
        ...levels.map((level) => ({ value: level.value, label: level.label, total: counts.levels[level.value], color: levelColor(level) })),
    ];
    const toNumber = (value: string) => (value === '' ? null : Number(value));

    return (
        <VmsLayout>
            <Head title="Master List" />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-lg font-bold">Master List</h1>
                <div className="flex items-center gap-3">
                    <span role="status" className="text-vms-mute text-xs">
                        {notice}
                    </span>
                    <button type="button" className={listButtonClass} onClick={copy} disabled={copying || voters.total === 0}>
                        <Copy className="size-3.5" />
                        Copy to Excel
                    </button>
                    <Link href="/voters/create" className={cn(listButtonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}>
                        + Add voter
                    </Link>
                </div>
            </div>

            <p className="text-vms-mute mt-2 text-xs">Click a group below to show only its voters. Click it again to show everyone.</p>

            <div className="border-vms-line bg-vms-line mt-1.5 grid grid-cols-2 gap-px overflow-hidden rounded-lg border sm:grid-cols-3 xl:grid-cols-6">
                {strip.map((item) => {
                    const active = filters.level === item.value;

                    return (
                        <button
                            key={item.label}
                            type="button"
                            aria-pressed={active}
                            onClick={() => show({ level: active ? null : item.value })}
                            className={cn(
                                'cursor-pointer border-b-[3px] px-3 py-2.5 text-left',
                                active ? 'border-b-vms-slate bg-[#eef2f8]' : 'hover:bg-vms-soft border-b-transparent bg-white',
                            )}
                        >
                            <span className="text-vms-mute flex items-center gap-1.5 text-[11.5px]">
                                {item.color && <i className="size-2 shrink-0 rounded-full" style={{ background: item.color }} />}
                                <span className="truncate">{item.label}</span>
                            </span>
                            <span className="mt-0.5 block text-xl font-bold tabular-nums">{number(item.total)}</span>
                        </button>
                    );
                })}
            </div>

            <div className="border-vms-line mt-3 overflow-hidden rounded-lg border bg-white">
                <div className="flex flex-wrap items-center gap-2 p-2.5">
                    <input
                        type="search"
                        value={search}
                        onChange={(event) => type(event.target.value)}
                        placeholder="Search name or phone"
                        aria-label="Search name or phone"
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
                        <option value="1">Visited</option>
                        <option value="0">For visit</option>
                    </FilterSelect>
                    <FilterSelect label="Sector" value={filters.sector} onChange={(value) => show({ sector: value || null })}>
                        <option value="">Any sector</option>
                        {sectors.map((sector) => (
                            <option key={sector.value} value={sector.value}>
                                {sector.label}
                            </option>
                        ))}
                    </FilterSelect>
                </div>

                <div className="text-vms-mute flex items-center gap-3 px-2.5 pb-2 text-xs">
                    <span>
                        {number(voters.total)} {voters.total === 1 ? 'person' : 'people'} found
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
                                <th className="px-2.5 font-semibold whitespace-nowrap">Sectors</th>
                            </tr>
                        </thead>
                        <tbody>
                            {voters.rows.map((voter, index) => {
                                const level = levelOf(levels, voter.affiliation);
                                const stripe = level ? (level.value === 2 ? '#9aa3b2' : level.color) : 'transparent';

                                return (
                                    <tr
                                        key={voter.id}
                                        onClick={(event) => open(event, voter, voters.from + index)}
                                        className="border-vms-line hover:bg-vms-soft h-7 cursor-pointer border-b whitespace-nowrap"
                                    >
                                        <td className="text-vms-mute px-2.5 text-right tabular-nums" style={{ boxShadow: `inset 3px 0 0 ${stripe}` }}>
                                            {voters.from + index}
                                        </td>
                                        <td className="px-2.5 font-semibold">
                                            <Link href={recordUrl(voter.uuid, filters, voters.from + index)} className="hover:underline">
                                                {voter.name}
                                            </Link>
                                        </td>
                                        <td className={cn('px-2.5 tabular-nums', !voter.contact && 'text-vms-mute')}>
                                            {voter.contact ?? 'Not recorded'}
                                        </td>
                                        <td className="px-2.5 tabular-nums">{voter.age ?? '—'}</td>
                                        <td className="px-2.5">{voter.barangay}</td>
                                        <td className="px-2.5">{voter.municipality}</td>
                                        <td className="px-2.5">
                                            {level ? (
                                                <span className="inline-flex items-center gap-1.5">
                                                    <i className="size-2.5 shrink-0 rounded-[2px]" style={{ background: levelColor(level) }} />
                                                    {level.label}
                                                </span>
                                            ) : (
                                                <span className="text-vms-mute">{voter.status ?? '—'}</span>
                                            )}
                                        </td>
                                        <td className="px-2.5">
                                            {!voter.isVoter ? (
                                                <span className="text-vms-mute">—</span>
                                            ) : voter.visited ? (
                                                <span className="text-vms-ok inline-flex items-center gap-1">
                                                    <Check className="size-3.5" />
                                                    Visited
                                                </span>
                                            ) : (
                                                'For visit'
                                            )}
                                        </td>
                                        <td className={cn('px-2.5', voter.sectors.length === 0 && 'text-vms-mute')}>
                                            {voter.sectors.length > 0 ? voter.sectors.join(', ') : '—'}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {voters.total === 0 && (
                    <div className="text-vms-mute p-8 text-center text-[13px]">
                        {filtered ? (
                            <>
                                No one matches these filters.{' '}
                                <button type="button" onClick={clear} className="text-vms-ink cursor-pointer font-semibold underline">
                                    Clear all filters
                                </button>
                            </>
                        ) : (
                            'No records yet.'
                        )}
                    </div>
                )}

                {voters.total > 0 && <Pager filters={filters} shown={voters} onChange={show} />}
            </div>
        </VmsLayout>
    );
}
