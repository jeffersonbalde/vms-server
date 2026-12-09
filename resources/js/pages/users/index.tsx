import { listButtonClass, Pager } from '@/components/list-controls';
import VmsLayout from '@/layouts/app/vms-layout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';

type Level = 'top' | 'municipality' | 'barangay' | 'purok' | 'log';

interface Holder {
    id: number;
    name: string;
    isActive: boolean;
}

interface Place {
    key: string;
    place: string;
    level: string;
    parent: string | null;
    grandparent: string | null;
    users: Holder[];
    covered: number | null;
    known: number | null;
    count: number | null;
    add: Record<string, string | number>;
}

interface Entry {
    id: number;
    at: string | null;
    by: string | null;
    description: string;
    person: { uuid: string; name: string } | null;
}

interface Filters {
    level: Level;
    q: string;
    municipality: number | null;
    barangay: number | null;
    gaps: boolean;
    user: number | null;
    per_page: string;
    page: number;
}

interface UsersProps {
    filters: Filters;
    counts: { top: number; municipality: number; barangay: number; purok: number };
    unplaced: { total: number; people: { id: number; name: string }[] };
    options: { municipalities: { id: number; name: string }[]; barangays: { id: number; name: string }[] };
    places: { rows: Place[]; total: number; from: number; to: number; lastPage: number };
    history: Entry[];
    subject: { id: number; name: string; role: string; area: string } | null;
    saved: string | null;
}

const TABS: { level: Level; label: string; count?: keyof UsersProps['counts'] }[] = [
    { level: 'top', label: 'Province and District', count: 'top' },
    { level: 'municipality', label: 'Municipality', count: 'municipality' },
    { level: 'barangay', label: 'Barangay', count: 'barangay' },
    { level: 'purok', label: 'Purok', count: 'purok' },
    { level: 'log', label: 'Activity log' },
];

const HEADINGS: Record<Exclude<Level, 'log'>, string[]> = {
    top: ['Place', 'Level', 'User', 'Status'],
    municipality: ['Municipality', 'District', 'Coordinator', 'Barangays', 'Status'],
    barangay: ['Barangay', 'Municipality', 'Coordinator', 'Puroks with a president', 'Status'],
    purok: ['Purok', 'Barangay', 'Municipality', 'President', 'Status'],
};

/** Only what is not the default goes into the address bar. */
function query(filters: Filters): Record<string, string | number> {
    const wanted: Record<string, string | number | boolean | null> = {
        level: filters.level === 'top' ? null : filters.level,
        q: filters.q,
        municipality: filters.municipality,
        barangay: filters.barangay,
        gaps: filters.gaps ? 1 : null,
        user: filters.user,
        per_page: filters.per_page === '25' ? null : filters.per_page,
        page: filters.page === 1 ? null : filters.page,
    };

    return Object.fromEntries(Object.entries(wanted).filter(([, value]) => value !== null && value !== '')) as Record<string, string | number>;
}

const addUrl = (add: Place['add']) => `/users/create?${new URLSearchParams(Object.entries(add).map(([key, value]) => [key, String(value)]))}`;

const moment = (iso: string | null) =>
    iso ? new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—';

function Table({ headings, children }: { headings: string[]; children: ReactNode }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full border-collapse text-[13px]">
                <thead>
                    <tr className="border-vms-slate text-vms-mute h-[30px] border-b-2 text-left text-[11px] uppercase">
                        {headings.map((heading) => (
                            <th key={heading} className="px-2.5 font-semibold whitespace-nowrap">
                                {heading}
                            </th>
                        ))}
                        <th className="w-px" />
                    </tr>
                </thead>
                <tbody>{children}</tbody>
            </table>
        </div>
    );
}

/** The accounts of a place, or a tag when nobody looks after it yet. */
function Holders({ users }: { users: Holder[] }) {
    if (!users.some((user) => user.isActive)) {
        return (
            <span className="inline-block rounded bg-[#fff4e5] px-1.5 py-px text-[11.5px] font-semibold text-[#9a4a08]">
                No user yet{users.length > 0 && ' (inactive account)'}
            </span>
        );
    }

    return (
        <>
            {users.map((user, index) => (
                <span key={user.id}>
                    {index > 0 && ', '}
                    <Link
                        href={`/users/${user.id}/edit`}
                        className={cn('font-semibold hover:underline', !user.isActive && 'text-vms-mute font-normal')}
                    >
                        {user.name}
                    </Link>
                </span>
            ))}
        </>
    );
}

function Status({ users }: { users: Holder[] }) {
    const active = users.some((user) => user.isActive);

    return <span className={active ? 'text-vms-ok font-semibold' : 'text-vms-mute'}>{active ? 'Active' : users.length > 0 ? 'Inactive' : '—'}</span>;
}

function Coverage({ place }: { place: Place }) {
    const covered = place.covered ?? 0;
    const known = place.known ?? 0;
    const missing = known - covered;

    return (
        <span className="tabular-nums">
            {covered} of {known}
            {missing > 0 && (
                <span className="ml-1.5 rounded bg-[#fff4e5] px-1.5 py-px text-[11.5px] font-semibold text-[#9a4a08]">{missing} missing</span>
            )}
        </span>
    );
}

function Cells({ level, place }: { level: Exclude<Level, 'log'>; place: Place }) {
    const people = <Holders users={place.users} />;

    switch (level) {
        case 'top':
            return (
                <>
                    <td className="px-2.5 font-semibold">{place.place}</td>
                    <td className="px-2.5">{place.level}</td>
                    <td className="px-2.5">{people}</td>
                </>
            );
        case 'municipality':
            return (
                <>
                    <td className="px-2.5 font-semibold">{place.place}</td>
                    <td className="px-2.5">{place.parent}</td>
                    <td className="px-2.5">{people}</td>
                    <td className="px-2.5 tabular-nums">{place.count}</td>
                </>
            );
        case 'barangay':
            return (
                <>
                    <td className="px-2.5 font-semibold">{place.place}</td>
                    <td className="px-2.5">{place.parent}</td>
                    <td className="px-2.5">{people}</td>
                    <td className="px-2.5">
                        <Coverage place={place} />
                    </td>
                </>
            );
        case 'purok':
            return (
                <>
                    <td className="px-2.5 font-semibold">{place.place}</td>
                    <td className="px-2.5">{place.parent}</td>
                    <td className="px-2.5">{place.grandparent}</td>
                    <td className="px-2.5">{people}</td>
                </>
            );
    }
}

export default function Users({ filters, counts, unplaced, options, places, history, subject, saved }: UsersProps) {
    const [search, setSearch] = useState(filters.q);
    const [loading, setLoading] = useState(false);
    const wanted = useRef(filters);
    const timer = useRef<number | undefined>(undefined);
    const level = filters.level;

    useEffect(() => {
        wanted.current = filters;
    }, [filters]);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    const show = (changes: Partial<Filters>, resetPage = true) => {
        wanted.current = { ...wanted.current, ...(resetPage ? { page: 1 } : {}), ...changes };
        router.get('/users', query(wanted.current), {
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
        timer.current = window.setTimeout(() => show({ q: value.trim() }), 350);
    };

    // Each tab starts clean, so a filter from another level never hides rows here.
    const openTab = (next: Level) => {
        window.clearTimeout(timer.current);
        setSearch('');
        wanted.current = { ...wanted.current, level: next, q: '', municipality: null, barangay: null, gaps: false, user: null, page: 1 };
        show({}, false);
    };

    const tab = TABS.find((entry) => entry.level === level);
    const withChoices = level === 'barangay' || level === 'purok';
    const filtered = filters.q !== '' || filters.municipality !== null || filters.barangay !== null || filters.gaps;

    return (
        <VmsLayout>
            <Head title="Users" />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 className="text-lg font-bold">Users</h1>
                    <p className="text-vms-mute text-xs">
                        One account looks after each place. Pick a level to see who is in charge of every place in it.
                    </p>
                </div>
                <Link href="/users/create" className={cn(listButtonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}>
                    + Add user
                </Link>
            </div>

            {saved && (
                <div role="status" className="border-vms-ok text-vms-ok mt-3 border-l-4 bg-[#e7f5ef] px-3.5 py-2 text-[12.5px] font-semibold">
                    ✓ {saved}
                </div>
            )}

            {unplaced.total > 0 && (
                <div role="alert" className="mt-3 border-l-4 border-[#d9822b] bg-[#fff4e5] px-3.5 py-2 text-[12.5px] text-[#9a4a08]">
                    <b>
                        {unplaced.total} {unplaced.total === 1 ? 'account has' : 'accounts have'} no complete area
                    </b>{' '}
                    so {unplaced.total === 1 ? 'it' : 'they'} cannot be shown in a place:{' '}
                    {unplaced.people.map((person, index) => (
                        <span key={person.id}>
                            {index > 0 && ', '}
                            <Link href={`/users/${person.id}/edit`} className="font-semibold underline">
                                {person.name}
                            </Link>
                        </span>
                    ))}
                    {unplaced.total > unplaced.people.length && ` and ${unplaced.total - unplaced.people.length} more`}
                </div>
            )}

            <div role="tablist" className="border-vms-line mt-3 flex flex-wrap gap-x-5 border-b">
                {TABS.map((entry) => (
                    <button
                        key={entry.level}
                        type="button"
                        role="tab"
                        aria-selected={entry.level === level}
                        onClick={() => entry.level !== level && openTab(entry.level)}
                        className={cn(
                            '-mb-px cursor-pointer border-b-2 pb-2 text-[13px]',
                            entry.level === level ? 'border-vms-slate text-vms-ink font-bold' : 'text-vms-mute hover:text-vms-ink border-transparent',
                        )}
                    >
                        {entry.label}
                        {entry.count && <span className="text-vms-mute ml-1.5 text-[11.5px] font-normal tabular-nums">{counts[entry.count]}</span>}
                    </button>
                ))}
            </div>

            {level === 'log' ? (
                <>
                    {filters.user !== null ? (
                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-[13px]">
                                Activity of <b>{subject?.name ?? 'a removed account'}</b>
                                {subject && (
                                    <span className="text-vms-mute">
                                        {' · '}
                                        {subject.role} · {subject.area}
                                    </span>
                                )}
                            </p>
                            <span className="flex gap-2">
                                {subject && (
                                    <Link href={`/users/${subject.id}/edit`} className={listButtonClass}>
                                        Open account
                                    </Link>
                                )}
                                <button type="button" onClick={() => openTab('log')} className={listButtonClass}>
                                    Show everyone
                                </button>
                            </span>
                        </div>
                    ) : (
                        <p className="text-vms-mute mt-2 text-xs">The latest changes and copies of everyone, newest first.</p>
                    )}
                    <div className="border-vms-line mt-2 overflow-hidden rounded-lg border bg-white">
                        {history.length === 0 ? (
                            <p className="text-vms-mute p-6 text-center text-[13px]">
                                {filters.user !== null ? 'This account has no activity yet.' : 'No activity yet.'}
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-[13px]">
                                    <thead>
                                        <tr className="border-vms-slate text-vms-mute h-[30px] border-b-2 text-left text-[11px] uppercase">
                                            {['Date and time', 'User', 'Activity'].map((heading) => (
                                                <th key={heading} className="px-2.5 font-semibold whitespace-nowrap">
                                                    {heading}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {history.map((entry) => (
                                            <tr key={entry.id} className="border-vms-line h-7 border-b last:border-b-0">
                                                <td className="px-2.5 whitespace-nowrap">{moment(entry.at)}</td>
                                                <td className="px-2.5 whitespace-nowrap">{entry.by ?? '—'}</td>
                                                <td className="px-2.5">
                                                    {entry.description}
                                                    {entry.person && (
                                                        <>
                                                            {' · '}
                                                            <Link
                                                                href={`/voters/${entry.person.uuid}`}
                                                                className="font-semibold text-blue-700 hover:underline"
                                                            >
                                                                {entry.person.name}
                                                            </Link>
                                                        </>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </>
            ) : (
                <>
                    {level !== 'top' && (
                        <div className="mt-3 flex flex-wrap items-center gap-2">
                            <input
                                type="search"
                                aria-label="Search places or users"
                                value={search}
                                onChange={(event) => type(event.target.value)}
                                placeholder="Search a place or a user"
                                className="border-vms-line2 h-8 w-full rounded-md border bg-white px-2.5 text-[13px] sm:w-64"
                            />
                            {withChoices && (
                                <select
                                    aria-label="Municipality"
                                    value={filters.municipality ?? ''}
                                    onChange={(event) =>
                                        show({ municipality: event.target.value ? Number(event.target.value) : null, barangay: null })
                                    }
                                    className={cn(
                                        'h-8 rounded-md border bg-white px-2 text-[13px] sm:max-w-56',
                                        filters.municipality === null ? 'border-vms-line2' : 'border-vms-slate font-semibold',
                                    )}
                                >
                                    <option value="">All municipalities</option>
                                    {options.municipalities.map((place) => (
                                        <option key={place.id} value={place.id}>
                                            {place.name}
                                        </option>
                                    ))}
                                </select>
                            )}
                            {level === 'purok' && (
                                <select
                                    aria-label="Barangay"
                                    value={filters.barangay ?? ''}
                                    disabled={filters.municipality === null}
                                    onChange={(event) => show({ barangay: event.target.value ? Number(event.target.value) : null })}
                                    className={cn(
                                        'h-8 rounded-md border bg-white px-2 text-[13px] disabled:opacity-40 sm:max-w-56',
                                        filters.barangay === null ? 'border-vms-line2' : 'border-vms-slate font-semibold',
                                    )}
                                >
                                    <option value="">{filters.municipality === null ? 'Pick a municipality first' : 'All barangays'}</option>
                                    {options.barangays.map((place) => (
                                        <option key={place.id} value={place.id}>
                                            {place.name}
                                        </option>
                                    ))}
                                </select>
                            )}
                            <label className="flex cursor-pointer items-center gap-1.5 text-[13px]">
                                <input type="checkbox" checked={filters.gaps} onChange={(event) => show({ gaps: event.target.checked })} />
                                Only places with no active user
                            </label>
                            {filtered && (
                                <button type="button" onClick={() => openTab(level)} className="text-vms-mute cursor-pointer text-xs underline">
                                    Clear
                                </button>
                            )}
                        </div>
                    )}

                    <div className={cn('border-vms-line mt-3 overflow-hidden rounded-lg border bg-white', loading && 'opacity-60')}>
                        {places.rows.length === 0 ? (
                            <p className="text-vms-mute p-6 text-center text-[13px]">
                                {filtered ? 'No place matches these filters.' : `No ${tab?.label.toLowerCase()} places yet.`}
                            </p>
                        ) : (
                            <Table headings={HEADINGS[level]}>
                                {places.rows.map((place) => (
                                    <tr key={place.key} className="border-vms-line hover:bg-vms-soft h-9 border-b whitespace-nowrap last:border-b-0">
                                        <Cells level={level} place={place} />
                                        <td className="px-2.5">
                                            <Status users={place.users} />
                                        </td>
                                        <td className="px-2.5 text-right text-xs whitespace-nowrap">
                                            {place.users.length > 0 && (
                                                <Link
                                                    href={`/users?level=log&user=${place.users[0].id}`}
                                                    className="text-vms-mute mr-3 hover:underline"
                                                >
                                                    Activity
                                                </Link>
                                            )}
                                            {place.users.some((user) => user.isActive) ? (
                                                <Link
                                                    href={`/users/${place.users[0].id}/edit`}
                                                    className="text-xs font-semibold text-blue-700 hover:underline"
                                                >
                                                    Change
                                                </Link>
                                            ) : (
                                                <Link href={addUrl(place.add)} className="text-xs font-semibold text-blue-700 hover:underline">
                                                    Add user
                                                </Link>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </Table>
                        )}
                        {level !== 'top' && places.total > 0 && (
                            <Pager filters={filters} shown={places} onChange={(changes) => show(changes, changes.page === undefined)} />
                        )}
                    </div>
                </>
            )}
        </VmsLayout>
    );
}
