import { FilterSelect, listButtonClass, Pager, SortHeader } from '@/components/list-controls';
import ManagePrograms, { type Program } from '@/components/manage-programs';
import { useCopyRows, useListFilters } from '@/hooks/use-list';
import VmsLayout from '@/layouts/app/vms-layout';
import { recordUrl, type ListFilters } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { Copy, Settings2 } from 'lucide-react';
import { useState, type MouseEvent } from 'react';

interface Filters extends ListFilters {
    /** "any" for everyone in a program, or a program's number. */
    program: string;
}

interface Row {
    uuid: string;
    name: string;
    barangay: string;
    municipality: string;
    purok: string | null;
    program: string | null;
}

interface Place {
    id: number;
    name: string;
}

interface ProgramsProps {
    filters: Filters;
    programs: Program[];
    counts: { any: number; programs: Record<number, number> };
    options: { municipalities: Place[]; barangays: Place[]; puroks: string[] };
    people: { rows: Row[]; total: number; from: number; to: number; lastPage: number };
    canManage: boolean;
    /** How many are in each program altogether, for the one who can remove them. */
    everyone: Record<number, number>;
    nameLimit: number;
}

const sortable = [
    { key: 'name', label: 'Name' },
    { key: 'barangay', label: 'Barangay' },
    { key: 'municipality', label: 'Municipality' },
];

/** Clearing the filters keeps the chosen program. */
const noFilters: Partial<Filters> = { q: '', municipality: null, barangay: null, purok: null, page: 1 };

const number = (value: number) => value.toLocaleString('en-US');

export default function GovernmentPrograms({ filters, programs, counts, options, people, canManage, everyone, nameLimit }: ProgramsProps) {
    const { search, loading, show, type, clear, sortBy } = useListFilters('/programs', filters, noFilters);
    const { notice, copying, copy } = useCopyRows('/programs/copy', filters);
    const [managing, setManaging] = useState(false);

    const open = (event: MouseEvent, person: Row, at: number) => {
        // The name is a real link, and selecting text should not leave the page.
        if (!(event.target as HTMLElement).closest('a') && !window.getSelection()?.toString()) {
            router.get(recordUrl(person.uuid, filters, at, 'programs'));
        }
    };

    const filtered = Boolean(filters.q) || [filters.municipality, filters.barangay, filters.purok].some((value) => value !== null);
    const choices = [
        { value: 'any', label: 'All programs', total: counts.any },
        ...programs.map((program) => ({ value: String(program.id), label: program.name, total: counts.programs[program.id] ?? 0 })),
    ];
    const toNumber = (value: string) => (value === '' ? null : Number(value));

    return (
        <VmsLayout>
            <Head title="Government Programs" />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-lg font-bold">Government Programs</h1>
                <div className="flex flex-wrap items-center gap-3">
                    <span role="status" className="text-vms-mute text-xs">
                        {notice}
                    </span>
                    <button type="button" className={listButtonClass} onClick={copy} disabled={copying || people.total === 0}>
                        <Copy className="size-3.5" />
                        Copy to Excel
                    </button>
                    {canManage && (
                        <button
                            type="button"
                            className={cn(listButtonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                            onClick={() => setManaging(true)}
                        >
                            <Settings2 className="size-3.5" />
                            Manage programs
                        </button>
                    )}
                </div>
            </div>

            <div className="mt-3 grid items-start gap-3 md:grid-cols-[210px_minmax(0,1fr)]">
                <nav aria-label="Programs" className="border-vms-line overflow-hidden rounded-lg border bg-white">
                    {choices.map((choice) => {
                        const active = filters.program === choice.value;

                        return (
                            <button
                                key={choice.value}
                                type="button"
                                aria-pressed={active}
                                onClick={() => show({ program: choice.value })}
                                className={cn(
                                    'border-vms-line flex w-full cursor-pointer items-center justify-between gap-2 border-b px-3.5 py-2.5 text-left text-[13px] last:border-b-0',
                                    active ? 'bg-vms-slate font-semibold text-white' : 'hover:bg-vms-soft',
                                )}
                            >
                                <span className="min-w-0 [overflow-wrap:anywhere]">{choice.label}</span>
                                <span className="tabular-nums">{number(choice.total)}</span>
                            </button>
                        );
                    })}
                </nav>

                <div className="border-vms-line min-w-0 overflow-hidden rounded-lg border bg-white">
                    <div className="flex flex-wrap items-center gap-2 p-2.5">
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => type(event.target.value)}
                            placeholder="Search name or phone"
                            aria-label="Search name or phone"
                            maxLength={100}
                            className="border-vms-line2 h-8 w-full rounded-md border px-2.5 text-[13px] sm:w-52"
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
                        <FilterSelect
                            label="Barangay"
                            value={filters.barangay}
                            onChange={(value) => show({ barangay: toNumber(value), purok: null })}
                        >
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
                    </div>

                    <div className="text-vms-mute flex items-center gap-3 px-2.5 pb-2 text-xs">
                        <span>
                            {number(people.total)} {people.total === 1 ? 'person' : 'people'} found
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
                                    {sortable.map((column) => (
                                        <SortHeader key={column.key} column={column} filters={filters} onSort={sortBy} />
                                    ))}
                                    <th className="px-2.5 font-semibold">Purok</th>
                                    <th className="px-2.5 font-semibold">Program</th>
                                </tr>
                            </thead>
                            <tbody>
                                {people.rows.map((person, index) => (
                                    <tr
                                        key={person.uuid}
                                        onClick={(event) => open(event, person, people.from + index)}
                                        className="border-vms-line hover:bg-vms-soft h-7 cursor-pointer border-b whitespace-nowrap"
                                    >
                                        <td className="text-vms-mute px-2.5 text-right tabular-nums">{people.from + index}</td>
                                        <td className="px-2.5 font-semibold">
                                            <Link href={recordUrl(person.uuid, filters, people.from + index, 'programs')} className="hover:underline">
                                                {person.name}
                                            </Link>
                                        </td>
                                        <td className="px-2.5">{person.barangay}</td>
                                        <td className="px-2.5">{person.municipality}</td>
                                        <td className="px-2.5">{person.purok ?? '—'}</td>
                                        <td className={cn('px-2.5', !person.program && 'text-vms-mute')}>{person.program ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {people.total === 0 && (
                        <p className="text-vms-mute p-8 text-center text-[13px]">No one matches this program and these filters.</p>
                    )}

                    {people.total > 0 && <Pager filters={filters} shown={people} onChange={show} />}
                </div>
            </div>

            {canManage && (
                <ManagePrograms open={managing} onClose={() => setManaging(false)} programs={programs} counts={everyone} nameLimit={nameLimit} />
            )}
        </VmsLayout>
    );
}
