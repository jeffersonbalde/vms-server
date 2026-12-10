import { listButtonClass } from '@/components/list-controls';
import VmsLayout from '@/layouts/app/vms-layout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

interface Program {
    uuid: string;
    name: string;
    date: string;
    municipality: string;
    barangay: string;
    purok: string | null;
    joined: number;
}

interface Person {
    uuid: string;
    name: string;
    purok: string | null;
    joined: boolean;
}

interface Filters {
    q: string;
    joined: boolean;
    page: number;
}

interface ShowProps {
    program: Program;
    filters: Filters;
    people: { rows: Person[]; total: number; from: number; to: number; lastPage: number };
    saved: string | null;
}

const number = (value: number) => value.toLocaleString('en-US');

/** The date is a plain calendar day, so it must not shift with the time zone. */
const day = (date: string) => {
    const [year, month, dayOfMonth] = date.split('-').map(Number);

    return new Date(year, month - 1, dayOfMonth).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
};

export default function CampaignShow({ program, filters, people, saved }: ShowProps) {
    const address = `/campaign/${program.uuid}`;
    const [search, setSearch] = useState(filters.q);
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState<string[]>([]);
    const [loading, setLoading] = useState(false);
    const typed = useRef(false);

    const show = (changes: Partial<Filters>) => {
        const next = { ...filters, page: 1, ...changes };

        router.get(
            address,
            { ...(next.q ? { q: next.q } : {}), ...(next.joined ? { joined: 1 } : {}), ...(next.page > 1 ? { page: next.page } : {}) },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    // The list follows the typing a moment after it stops.
    useEffect(() => {
        if (!typed.current) {
            return;
        }

        const wait = setTimeout(() => show({ q: search.trim() }), 300);

        return () => clearTimeout(wait);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const toggle = (person: Person) => {
        const url = `${address}/people/${person.uuid}`;
        const options = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setBusy((current) => [...current, person.uuid]),
            onFinish: () => setBusy((current) => current.filter((uuid) => uuid !== person.uuid)),
        };

        if (person.joined) {
            router.delete(url, options);
        } else {
            router.post(url, {}, options);
        }
    };

    const filtered = filters.q !== '' || filters.joined;

    return (
        <VmsLayout>
            <Head title={program.name} />

            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <Link href="/campaign" className="text-vms-mute text-xs font-semibold hover:underline">
                        ‹ All programs
                    </Link>
                    <h1 className="mt-1 text-lg font-bold">{program.name}</h1>
                    <p className="text-vms-mute text-xs">
                        {day(program.date)} · {program.purok && `Purok ${program.purok}, `}
                        {program.barangay}, {program.municipality}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {asking ? (
                        <>
                            <span className="text-[13px]">Delete this program?</span>
                            <button
                                type="button"
                                onClick={() => router.delete(address)}
                                className={cn(listButtonClass, 'border-red-600 font-semibold text-red-700')}
                            >
                                Yes, delete
                            </button>
                            <button type="button" onClick={() => setAsking(false)} className={listButtonClass}>
                                Cancel
                            </button>
                        </>
                    ) : (
                        <>
                            <Link href={`${address}/edit`} className={listButtonClass}>
                                Edit
                            </Link>
                            <button type="button" onClick={() => setAsking(true)} className={cn(listButtonClass, 'text-red-700')}>
                                Delete
                            </button>
                        </>
                    )}
                </div>
            </div>

            {saved && (
                <div role="status" className="border-vms-ok text-vms-ok mt-3 border-l-4 bg-[#e7f5ef] px-3.5 py-2 text-[12.5px] font-semibold">
                    ✓ {saved}
                </div>
            )}

            <section className="border-vms-line mt-3 overflow-hidden rounded-lg border bg-white">
                <div className="border-vms-line border-b px-4 py-2.5 text-[13px]">
                    <b className="tabular-nums">{number(program.joined)} joined</b>
                    <span className="text-vms-mute"> · tick the voters of {program.barangay} who came</span>
                </div>

                <div className="flex flex-wrap items-center gap-2 p-2.5">
                    <input
                        type="search"
                        value={search}
                        onChange={(event) => {
                            typed.current = true;
                            setSearch(event.target.value);
                        }}
                        placeholder="Search a name"
                        aria-label="Search a name"
                        className="border-vms-line2 h-8 w-full rounded-md border px-2.5 text-[13px] sm:w-64"
                    />
                    <label className="flex cursor-pointer items-center gap-1.5 text-[13px]">
                        <input type="checkbox" checked={filters.joined} onChange={(event) => show({ joined: event.target.checked })} />
                        Joined only
                    </label>
                </div>

                <ul className={cn('transition-opacity', loading && 'opacity-50')} aria-busy={loading}>
                    {people.rows.map((person) => (
                        <li key={person.uuid} className="border-vms-line border-t">
                            <label className="hover:bg-vms-soft flex cursor-pointer items-center gap-3 px-4 py-2 text-[13px]">
                                <input
                                    type="checkbox"
                                    checked={person.joined}
                                    disabled={busy.includes(person.uuid)}
                                    onChange={() => toggle(person)}
                                    className="size-4"
                                />
                                <span className={cn(person.joined && 'font-semibold')}>{person.name}</span>
                                {person.purok && <span className="text-vms-mute ml-auto text-xs">Purok {person.purok}</span>}
                            </label>
                        </li>
                    ))}
                </ul>

                {people.total === 0 && (
                    <div className="border-vms-line text-vms-mute border-t p-8 text-center text-[13px]">
                        {filtered ? 'No one matches.' : `No voters are recorded in ${program.barangay} yet.`}
                    </div>
                )}

                {people.total > 0 && (
                    <div className="border-vms-line flex flex-wrap items-center justify-between gap-2 border-t p-2.5 text-xs">
                        <span className="text-vms-mute tabular-nums">
                            {number(people.from)}–{number(people.to)} of {number(people.total)}
                        </span>
                        {people.lastPage > 1 && (
                            <nav className="flex gap-1" aria-label="Pages">
                                <button
                                    type="button"
                                    className={listButtonClass}
                                    disabled={filters.page <= 1}
                                    onClick={() => show({ page: filters.page - 1 })}
                                >
                                    Prev
                                </button>
                                <span className="text-vms-mute self-center px-1 tabular-nums">
                                    Page {filters.page} of {people.lastPage}
                                </span>
                                <button
                                    type="button"
                                    className={listButtonClass}
                                    disabled={filters.page >= people.lastPage}
                                    onClick={() => show({ page: filters.page + 1 })}
                                >
                                    Next
                                </button>
                            </nav>
                        )}
                    </div>
                )}
            </section>
        </VmsLayout>
    );
}
