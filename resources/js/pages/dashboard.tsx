import { AreaBoard, type Area, type LadderRow } from '@/components/area-board';
import { Bars, number, percentLabel, Progress, SplitBar, total, type Counts, type Group } from '@/components/dashboard-charts';
import VmsLayout from '@/layouts/app/vms-layout';
import { levelColor, levelOf, type Level } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { type ReactNode } from 'react';

interface Filters {
    district: number | null;
    municipality: number | null;
    barangay: number | null;
    purok: string | null;
}

interface PersonRow {
    uuid: string;
    name: string;
    barangay: string;
}

interface Details {
    income: { label: string; total: number }[];
    education: { label: string; total: number }[];
    programs: { label: string; total: number }[];
    visits: { total: number; done: number }[];
    neutral: { total: number; people: (PersonRow & { age: number | null })[] };
    leaders: { total: number; rows: (PersonRow & { members: number; counts: Counts })[] };
    switches: { days: number; total: number; rows: { from: number; to: number; total: number }[] };
    concerns: { concern: string; label: string; total: number }[];
    followUps: number;
    sectors: { sector: string; label: string; total: number; done: number }[];
}

interface DashboardProps {
    filters: Filters;
    levels: Level[];
    groups: Group[];
    area: { name: string; registered: number | null };
    ladder: LadderRow[];
    details?: Details;
}

const choices = ['district', 'municipality', 'barangay', 'purok'] as const;

/** Only what differs from the starting view goes into the address bar. */
function dashboardUrl(filters: Filters): string {
    const query = new URLSearchParams();

    for (const key of choices) {
        if (filters[key] !== null) {
            query.set(key, String(filters[key]));
        }
    }

    const search = query.toString();

    return search ? `/dashboard?${search}` : '/dashboard';
}

function Panel({ title, subtitle, className, children }: { title: string; subtitle?: string; className?: string; children: ReactNode }) {
    return (
        <section className={cn('vms-rise border-vms-line min-w-0 rounded-lg border bg-white px-3.5 py-3', className)}>
            <h2 className="text-[13.5px] font-semibold">{title}</h2>
            {subtitle && <p className="text-vms-mute text-xs">{subtitle}</p>}
            <div className="mt-2.5 flex flex-1 flex-col">{children}</div>
        </section>
    );
}

function Table({ head, children }: { head: { label: string; right?: boolean }[]; children: ReactNode }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full border-collapse text-[12.5px]">
                <thead>
                    <tr className="border-vms-line text-vms-mute h-[30px] border-b text-[11px] uppercase">
                        {head.map((column) => (
                            <th key={column.label} className={cn('px-2 font-semibold whitespace-nowrap', column.right ? 'text-right' : 'text-left')}>
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>{children}</tbody>
            </table>
        </div>
    );
}

/** A row that opens the person's record, with the name as a real link. */
function RecordRow({ person, children }: { person: PersonRow; children: ReactNode }) {
    return (
        <tr
            onClick={(event) => {
                if (!(event.target as HTMLElement).closest('a')) {
                    router.get(`/voters/${person.uuid}`);
                }
            }}
            className="border-vms-line hover:bg-vms-soft h-8 cursor-pointer border-b whitespace-nowrap last:border-b-0"
        >
            <td className="px-2 font-semibold">
                <Link href={`/voters/${person.uuid}`}>{person.name}</Link>
            </td>
            {children}
        </tr>
    );
}

/** The details are counted right after the page shows. */
function DetailsLoading() {
    return (
        <div className="mb-3 grid animate-pulse gap-3 lg:grid-cols-3" role="status" aria-label="Loading the details">
            {[0, 1, 2].map((index) => (
                <div key={index} className="border-vms-line h-44 rounded-lg border bg-white" />
            ))}
        </div>
    );
}

function LevelName({ levels, value }: { levels: Level[]; value: number }) {
    const level = levelOf(levels, value);

    return (
        <span className="inline-flex items-center gap-1.5 font-semibold">
            <i className="size-2.5 shrink-0 rounded-[2px]" style={{ background: level ? levelColor(level) : '#b6bfcc' }} />
            {level?.label ?? 'No status'}
        </span>
    );
}

/** The Master List narrowed to a sector, inside the area on show. */
function sectorUrl(sector: string, filters: Filters, toVisit: boolean): string {
    const query = new URLSearchParams({ sector });

    for (const key of ['municipality', 'barangay', 'purok'] as const) {
        if (filters[key] !== null) {
            query.set(key, String(filters[key]));
        }
    }

    if (toVisit) {
        query.set('visit', '0');
    }

    return `/voters?${query.toString()}`;
}

function MoreDetails({ details, groups, levels, filters }: { details: Details; groups: Group[]; levels: Level[]; filters: Filters }) {
    // Neutral is always the last group.
    const neutral = groups[groups.length - 1];
    const neutralVoters = details.visits[groups.length - 1].total;
    const waiting =
        `${number(details.neutral.total)} not visited yet` +
        (neutralVoters ? ` (${percentLabel(details.neutral.total, neutralVoters)} of ${neutral.name.toLowerCase()} voters)` : '');

    return (
        <>
            <div className="mb-3 grid gap-3 lg:grid-cols-3">
                <Panel title="Income level">
                    <Bars rows={details.income} />
                </Panel>
                <Panel title="Education">
                    <Bars rows={details.education} />
                </Panel>
                <Panel title="Government program">
                    <Bars rows={details.programs} />
                </Panel>
            </div>

            <div className="mb-3 grid gap-3 lg:grid-cols-2">
                <Panel title="Campaign monitoring" subtitle="Visited and not yet visited">
                    {details.visits.map((counts, index) => (
                        <div key={index} className="my-2 text-[12.5px]">
                            <div className="mb-1 flex flex-wrap justify-between gap-x-2">
                                <b>{groups[index].name}</b>
                                <span className="text-vms-mute text-xs">
                                    {number(counts.done)} visited ({percentLabel(counts.done, counts.total)}) · {number(counts.total - counts.done)}{' '}
                                    not yet ({percentLabel(counts.total - counts.done, counts.total)})
                                </span>
                            </div>
                            <Progress done={counts.done} whole={counts.total} color={groups[index].color} />
                        </div>
                    ))}
                </Panel>
                <Panel title={`${neutral.name} voters to visit`} subtitle={waiting}>
                    {details.neutral.people.length === 0 ? (
                        <p className="text-vms-mute text-xs">No {neutral.name.toLowerCase()} voter is waiting for a visit.</p>
                    ) : (
                        <Table head={[{ label: 'Name' }, { label: 'Barangay' }, { label: 'Age', right: true }]}>
                            {details.neutral.people.map((person) => (
                                <RecordRow key={person.uuid} person={person}>
                                    <td className="px-2">{person.barangay}</td>
                                    <td className="px-2 text-right tabular-nums">{person.age ?? '—'}</td>
                                </RecordRow>
                            ))}
                        </Table>
                    )}
                </Panel>
            </div>

            <div className="mb-3 grid gap-3 lg:grid-cols-2">
                <Panel
                    title="Changed sides lately"
                    subtitle={`Voters who moved to another group in the last ${details.switches.days} days${details.switches.total ? ` · ${number(details.switches.total)} in all` : ''}`}
                >
                    {details.switches.rows.length === 0 ? (
                        <p className="text-vms-mute text-xs">Nobody has changed sides in this time.</p>
                    ) : (
                        <Table head={[{ label: 'From' }, { label: 'To' }, { label: 'Voters', right: true }]}>
                            {details.switches.rows.map((row) => (
                                <tr key={`${row.from}-${row.to}`} className="border-vms-line h-8 border-b whitespace-nowrap last:border-b-0">
                                    <td className="px-2">
                                        <LevelName levels={levels} value={row.from} />
                                    </td>
                                    <td className="px-2">
                                        <LevelName levels={levels} value={row.to} />
                                    </td>
                                    <td className="px-2 text-right tabular-nums">{number(row.total)}</td>
                                </tr>
                            ))}
                        </Table>
                    )}
                </Panel>
                <Panel
                    title="What households need"
                    subtitle={`Needs noted on visits and not yet resolved${details.followUps ? ` · ${number(details.followUps)} to come back to` : ''}`}
                >
                    {details.concerns.length === 0 ? (
                        <p className="text-vms-mute text-xs">No open need has been noted yet.</p>
                    ) : (
                        <Bars rows={details.concerns} />
                    )}
                </Panel>
            </div>

            <div className="mb-3 grid gap-3">
                <Panel title="Sectors" subtitle="Voters who may need special attention, and how many are still to be visited">
                    <Table
                        head={[
                            { label: 'Sector' },
                            { label: 'Voters', right: true },
                            { label: 'Visited', right: true },
                            { label: 'To visit', right: true },
                        ]}
                    >
                        {details.sectors.map((row) => (
                            <tr key={row.sector} className="border-vms-line h-8 border-b whitespace-nowrap last:border-b-0">
                                <td className="px-2">
                                    <Link href={sectorUrl(row.sector, filters, false)} className="font-semibold hover:underline">
                                        {row.label}
                                    </Link>
                                </td>
                                <td className="px-2 text-right tabular-nums">{number(row.total)}</td>
                                <td className="px-2 text-right tabular-nums">{number(row.done)}</td>
                                <td className="px-2 text-right tabular-nums">
                                    {row.total - row.done > 0 ? (
                                        <Link href={sectorUrl(row.sector, filters, true)} className="font-semibold hover:underline">
                                            {number(row.total - row.done)}
                                        </Link>
                                    ) : (
                                        0
                                    )}
                                </td>
                            </tr>
                        ))}
                    </Table>
                </Panel>
            </div>

            {details.leaders.total > 0 && (
                <Panel title="Community leaders and their reach" subtitle="Everyone connected through each leader's household">
                    <Table
                        head={[
                            { label: 'Leader' },
                            { label: 'Barangay' },
                            { label: 'Members', right: true },
                            { label: 'Voters', right: true },
                            ...groups.map((group) => ({ label: group.name, right: true })),
                            { label: 'Share' },
                        ]}
                    >
                        {details.leaders.rows.map((leader) => (
                            <RecordRow key={leader.uuid} person={leader}>
                                <td className="px-2">{leader.barangay}</td>
                                <td className="px-2 text-right tabular-nums">{number(leader.members)}</td>
                                <td className="px-2 text-right tabular-nums">{number(total(leader.counts))}</td>
                                {leader.counts.map((value, index) => (
                                    <td key={index} className="px-2 text-right tabular-nums">
                                        {number(value)}
                                        <span className="text-vms-mute ml-1.5 text-[11.5px]">{percentLabel(value, total(leader.counts))}</span>
                                    </td>
                                ))}
                                <td className="w-1/5 min-w-28 px-2">
                                    <SplitBar groups={groups} counts={leader.counts} />
                                </td>
                            </RecordRow>
                        ))}
                    </Table>
                    {details.leaders.total > details.leaders.rows.length && (
                        <p className="text-vms-mute mt-2 text-xs">
                            Showing the {details.leaders.rows.length} with the largest households, of {number(details.leaders.total)} leaders.
                        </p>
                    )}
                </Panel>
            )}
        </>
    );
}

/*
 * Only the dashboard shows the second group (Orange) to the left of the first
 * (Red). Neutral keeps its place, and the other pages keep the order of Settings.
 */

/** For lists with one entry per group, neutral last. */
function secondGroupFirst<T>(list: T[]): T[] {
    return [list[1], list[0], ...list.slice(2)];
}

/** For lists with one entry per level. Two groups face each other across neutral, so the whole line turns around. */
function secondLevelsFirst<T>(list: T[], groupCount: number): T[] {
    return groupCount === 2 ? [...list].reverse() : [...list.slice(2, 4), ...list.slice(0, 2), ...list.slice(4)];
}

function reordered(details: Details): Details {
    return {
        ...details,
        visits: secondGroupFirst(details.visits),
        leaders: { ...details.leaders, rows: details.leaders.rows.map((leader) => ({ ...leader, counts: secondGroupFirst(leader.counts) })) },
    };
}

export default function Dashboard({ filters, levels, groups, area, ladder, details }: DashboardProps) {
    const here = ladder.at(-1);
    // Neutral is one of the groups, but it is not a color group.
    const groupCount = groups.length - 1;
    const voters = here?.total ?? 0;
    const open = (chosen: Area) => dashboardUrl({ ...filters, ...chosen });

    return (
        <VmsLayout>
            <Head title="Dashboard" />

            <div className="mb-3 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-[19px] font-bold">Dashboard</h1>
                    <p className="text-vms-mute mt-0.5 text-[12.5px]">
                        {area.name}
                        {area.registered === null ? '' : ` · ${number(area.registered)} registered voters`} · {number(voters)} recorded in this system
                    </p>
                </div>
            </div>

            <section className="vms-rise border-vms-line mb-3 rounded-lg border bg-white p-3.5">
                {here === undefined ? (
                    <p className="text-vms-mute py-6 text-center text-[13px]">No area is assigned to this account yet.</p>
                ) : (
                    <AreaBoard
                        levels={secondLevelsFirst(levels, groupCount)}
                        ladder={ladder.map((row) => ({ ...row, counts: secondLevelsFirst(row.counts, groupCount) }))}
                        open={open}
                    />
                )}

                {here !== undefined && voters === 0 && (
                    <p className="text-vms-mute mt-3 text-center text-[13px]">
                        No voters are recorded for {here.name} yet.{' '}
                        {ladder.length > 1 ? (
                            <Link
                                href={open(ladder[ladder.length - 2].area)}
                                preserveState
                                preserveScroll
                                className="font-semibold text-blue-700 hover:underline"
                            >
                                Go up to {ladder[ladder.length - 2].name}
                            </Link>
                        ) : (
                            <Link href="/voters/create" className="font-semibold text-blue-700 hover:underline">
                                Add the first voter
                            </Link>
                        )}
                    </p>
                )}
            </section>

            {voters > 0 &&
                (details ? (
                    <MoreDetails details={reordered(details)} groups={secondGroupFirst(groups)} levels={levels} filters={filters} />
                ) : (
                    <DetailsLoading />
                ))}
        </VmsLayout>
    );
}
