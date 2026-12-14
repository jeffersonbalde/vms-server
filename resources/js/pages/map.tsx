import VmsLayout from '@/layouts/app/vms-layout';
import { type Level } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';

interface Area {
    district: number | null;
    municipality: number | null;
    barangay: number | null;
    purok: string | null;
}

interface Tile {
    name: string;
    total: number;
    counts: number[];
    visited: number;
    area: Area | null;
}

interface MapProps {
    filters: Area;
    levels: Level[];
    groups: { name: string; color: string }[];
    area: { name: string };
    trail: { level: string; name: string; area: Area }[];
    tiles: { level: 'district' | 'municipality' | 'barangay' | 'purok' | null; rows: Tile[]; silent: number };
}

type View = 'side' | 'visit';

const WORDS = { district: 'districts', municipality: 'municipalities', barangay: 'barangays', purok: 'puroks' };

/** The ink of the visit view: the deeper the tile, the more voters are still to be visited. */
const VISIT_INK = '#1f4e79';

const number = (value: number) => value.toLocaleString('en-US');

function query(area: Partial<Area>, extra: Record<string, string> = {}): string {
    const search = new URLSearchParams(extra);

    for (const [key, value] of Object.entries(area)) {
        if (value !== null && value !== undefined) {
            search.set(key, String(value));
        }
    }

    const text = search.toString();

    return text ? `?${text}` : '';
}

/** A colour moved towards white; 1 keeps it as it is. */
function tint(hex: string, strength: number): string {
    const [red, green, blue] = [1, 3, 5].map((from) => parseInt(hex.slice(from, from + 2), 16));
    const toward = (channel: number) => Math.round(255 - (255 - channel) * strength);

    return `#${[red, green, blue].map((channel) => toward(channel).toString(16).padStart(2, '0')).join('')}`;
}

/** White or dark writing, whichever reads better on the colour. */
function writingOn(hex: string): string {
    const [red, green, blue] = [1, 3, 5].map((from) => parseInt(hex.slice(from, from + 2), 16));

    return red * 0.299 + green * 0.587 + blue * 0.114 > 150 ? '#1b2432' : '#ffffff';
}

export default function AreaMap({ filters, levels, groups, area, trail, tiles }: MapProps) {
    const [view, setView] = useState<View>('side');

    // The five levels add up into the groups, neutral last.
    const byGroup = (counts: number[]) =>
        groups.map((group) => levels.reduce((sum, level, index) => (level.group === group.name ? sum + counts[index] : sum), 0));
    const neutral = groups.length - 1;
    const biggest = Math.max(...tiles.rows.map((tile) => tile.total), 1);

    const paint = (tile: Tile): { background: string; color: string; lead: string; tied: boolean } => {
        if (tile.total === 0) {
            return { background: '#f1f3f7', color: '#6b7585', lead: 'No voters yet', tied: false };
        }

        if (view === 'visit') {
            const left = (tile.total - tile.visited) / tile.total;
            const background = tint(VISIT_INK, 0.12 + 0.88 * left);

            return { background, color: writingOn(background), lead: '', tied: false };
        }

        const totals = byGroup(tile.counts);
        const top = Math.max(...totals);
        const leaders = totals.flatMap((total, index) => (total === top ? [index] : []));

        if (leaders.length > 1) {
            return { background: '#e5e8ee', color: '#1b2432', lead: 'Tied', tied: true };
        }

        const share = top / tile.total;
        const background = tint(groups[leaders[0]].color, 0.3 + 0.7 * Math.min(1, share * (leaders[0] === neutral ? 1.2 : 1.4)));

        return { background, color: writingOn(background), lead: groups[leaders[0]].name, tied: false };
    };

    const href = (tile: Tile): string | null => {
        if (tile.area === null) {
            return null;
        }

        // A purok is the lowest area: its voters are the next thing to look at.
        return tiles.level === 'purok'
            ? `/voters${query({ municipality: filters.municipality, barangay: filters.barangay, purok: tile.area.purok }, view === 'visit' ? { visit: '0' } : {})}`
            : `/map${query(tile.area)}`;
    };

    return (
        <VmsLayout>
            <Head title="Map" />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-lg font-bold">Map</h1>
                <div className="border-vms-line2 flex overflow-hidden rounded-md border" role="group" aria-label="What the map shows">
                    {(
                        [
                            ['side', 'Where voters stand'],
                            ['visit', 'Still to visit'],
                        ] as const
                    ).map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={view === value}
                            onClick={() => setView(value)}
                            className={cn(
                                'h-8 cursor-pointer px-3 text-[13px]',
                                view === value ? 'bg-vms-slate font-semibold text-white' : 'hover:bg-vms-soft bg-white',
                            )}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            </div>

            <nav aria-label="Area" className="text-vms-mute mt-2 flex flex-wrap items-center gap-1 text-[12.5px]">
                {trail.map((step, index) => (
                    <span key={step.level} className="inline-flex items-center gap-1">
                        {index > 0 && <ChevronRight className="size-3.5" />}
                        {index === trail.length - 1 ? (
                            <span className="text-vms-ink font-semibold">{step.name}</span>
                        ) : (
                            <Link href={`/map${query(step.area)}`} className="hover:text-vms-ink underline">
                                {step.name}
                            </Link>
                        )}
                    </span>
                ))}
                <Link href={`/dashboard${query(filters)}`} className="ml-3 underline">
                    Open in the dashboard
                </Link>
            </nav>

            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs" aria-label="Colours">
                {view === 'side' ? (
                    <>
                        {groups.map((group) => (
                            <span key={group.name} className="inline-flex items-center gap-1.5">
                                <i className="size-3 rounded-[2px]" style={{ background: group.color }} />
                                {group.name}
                            </span>
                        ))}
                        <span className="text-vms-mute">
                            Each area takes the colour of the group with the most voters. A deeper colour means a bigger lead.
                        </span>
                    </>
                ) : (
                    <>
                        <span className="inline-flex items-center gap-1.5">
                            <i className="size-3 rounded-[2px] border border-[#c4cad4]" style={{ background: tint(VISIT_INK, 0.12) }} />
                            All visited
                        </span>
                        <span className="inline-flex items-center gap-1.5">
                            <i className="size-3 rounded-[2px]" style={{ background: VISIT_INK }} />
                            Nobody visited yet
                        </span>
                    </>
                )}
            </div>

            {tiles.rows.length === 0 ? (
                <p className="text-vms-mute mt-6 text-center text-[13px]">
                    {tiles.level === null
                        ? `Purok is the lowest area. Open it in the Master List to see its voters.`
                        : 'No voters are recorded here yet.'}
                </p>
            ) : (
                <>
                    <p className="text-vms-mute mt-3 text-xs">
                        {area.name}: {tiles.rows.length} {WORDS[tiles.level as keyof typeof WORDS]}. Click one to open it.
                    </p>
                    <ul className="mt-1.5 grid grid-cols-[repeat(auto-fill,minmax(168px,1fr))] gap-2">
                        {tiles.rows.map((tile) => {
                            const look = paint(tile);
                            const link = href(tile);
                            const totals = byGroup(tile.counts);
                            const left = tile.total - tile.visited;
                            const body = (
                                <>
                                    <span className="block truncate text-[13px] leading-tight font-bold">{tile.name}</span>
                                    <span className="mt-1 block text-xl leading-none font-bold tabular-nums">{number(tile.total)}</span>
                                    <span className="block text-[11.5px] opacity-80">{tile.total === 1 ? 'voter' : 'voters'}</span>
                                    <span className="mt-2 block text-[11.5px] leading-snug">
                                        {view === 'visit' ? (
                                            tile.total === 0 ? null : (
                                                <>
                                                    <b className="tabular-nums">{number(left)}</b> still to visit
                                                    <br />
                                                    {Math.round((tile.visited / tile.total) * 100)}% visited
                                                </>
                                            )
                                        ) : tile.total === 0 ? null : (
                                            <span className="flex flex-wrap gap-x-2">
                                                {groups.map((group, index) => (
                                                    <span key={group.name} className="inline-flex items-center gap-1 tabular-nums">
                                                        <i className="size-2 rounded-full ring-1 ring-white/70" style={{ background: group.color }} />
                                                        {number(totals[index])}
                                                    </span>
                                                ))}
                                            </span>
                                        )}
                                    </span>
                                </>
                            );
                            const className = cn(
                                'block rounded-lg border border-black/5 px-3 py-2.5',
                                link && 'hover:ring-vms-slate cursor-pointer hover:ring-2',
                            );
                            const style = {
                                background: look.background,
                                color: look.color,
                                // Bigger areas stand a little taller, so the size of the place shows too.
                                minHeight: `${92 + Math.round((tile.total / biggest) * 40)}px`,
                            };
                            const label = `${tile.name}: ${number(tile.total)} voters${look.lead && look.lead !== 'No voters yet' ? `, ${look.tied ? 'tied' : `led by ${look.lead}`}` : ''}${view === 'visit' && tile.total ? `, ${number(left)} still to visit` : ''}`;

                            return (
                                <li key={tile.name}>
                                    {link ? (
                                        <Link href={link} className={className} style={style} aria-label={label}>
                                            {body}
                                        </Link>
                                    ) : (
                                        <div className={className} style={style} aria-label={label}>
                                            {body}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                    {tiles.silent > 0 && (
                        <p className="text-vms-mute mt-2 text-xs">
                            {tiles.silent} {tiles.silent === 1 ? 'municipality has' : 'municipalities have'} no voters recorded yet.
                        </p>
                    )}
                </>
            )}
        </VmsLayout>
    );
}
