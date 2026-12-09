import { CountUp, number, percentLabel, Tip, usePointer } from '@/components/dashboard-charts';
import { type Level } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { useState, type CSSProperties } from 'react';

/** The choices that name an area on the dashboard. */
export interface Area {
    district: number | null;
    municipality: number | null;
    barangay: number | null;
    purok: string | null;
}

export interface Choice {
    name: string;
    total: number;
    counts: number[];
    area: Area | null;
}

/** The areas one level below a ladder row. */
export interface Choices {
    level: 'district' | 'municipality' | 'barangay' | 'purok' | null;
    rows: Choice[];
    silent: number;
}

export interface LadderRow {
    level: 'province' | 'district' | 'municipality' | 'barangay' | 'purok';
    name: string;
    total: number;
    counts: number[];
    area: Area;
    choices: Choices;
}

const LEVELS = ['province', 'district', 'municipality', 'barangay', 'purok'] as const;

const LEVEL_WORDS = { province: 'Province', district: 'District', municipality: 'Municipality', barangay: 'Barangay', purok: 'Purok' };

const PLURAL_WORDS = { province: 'provinces', district: 'districts', municipality: 'municipalities', barangay: 'barangays', purok: 'puroks' };

/** The first column names the area; every level gets one more, so the width follows --levels. */
const columns = 'grid grid-cols-[minmax(170px,240px)_repeat(var(--levels),minmax(60px,1fr))] gap-1.5';

/** White or dark writing, whichever reads better on the colour. */
function writingOn(color: string): string {
    const hex = color.replace('#', '');
    const [red, green, blue] = [0, 2, 4].map((from) => parseInt(hex.slice(from, from + 2), 16));

    return red * 0.299 + green * 0.587 + blue * 0.114 > 160 ? '#1b2432' : '#ffffff';
}

/** Each of the five levels keeps its own colour: strong for an advocate, light for a supporter, grey for neutral. */
function look(level: Level): { background: string; color: string } {
    if (level.value === 2) {
        return { background: '#eceff4', color: '#4b5565' };
    }

    if (level.leaning) {
        return { background: `color-mix(in srgb, ${level.color} 20%, white)`, color: `color-mix(in srgb, ${level.color} 55%, black)` };
    }

    return { background: level.color, color: writingOn(level.color) };
}

/** The line along the top of a column heading. */
function edge(level: Level): string {
    if (level.value === 2) {
        return '#c4cad4';
    }

    return level.leaning ? `color-mix(in srgb, ${level.color} 35%, white)` : level.color;
}

/** One number of an area, with its share of the row under it. */
function Count({ level, value, whole }: { level: Level; value: number; whole: number }) {
    const { at, follow } = usePointer();

    return (
        <div
            {...follow}
            className={cn(
                'flex min-h-[54px] flex-col items-center justify-center rounded-lg leading-tight tabular-nums transition-shadow hover:shadow-[inset_0_0_0_2px_rgb(0_0_0/0.18)]',
                value === 0 && 'opacity-40',
            )}
            style={look(level)}
        >
            <span className="text-[15px] font-semibold">
                <CountUp value={value} />
            </span>
            <span className="text-xs font-medium opacity-85">{percentLabel(value, whole)}</span>

            {at && (
                <Tip at={at}>
                    <b className="block">{level.label}</b>
                    {number(value)} of {number(whole)} ({percentLabel(value, whole)})
                </Tip>
            )}
        </div>
    );
}

function Counts({ levels, counts }: { levels: Level[]; counts: number[] }) {
    const whole = counts.reduce((sum, value) => sum + value, 0);

    return (
        <>
            {levels.map((level, index) => (
                <Count key={level.value} level={level} value={counts[index]} whole={whole} />
            ))}
        </>
    );
}

/** An empty box for each level, for a row that cannot be used yet. */
function EmptyCounts({ size }: { size: number }) {
    return (
        <>
            {Array.from({ length: size }, (_, index) => (
                <div key={index} className="flex min-h-[54px] items-center justify-center rounded-lg bg-[#f4f5f8] text-[#b3bac6]">
                    –
                </div>
            ))}
        </>
    );
}

const labelClass = 'text-vms-mute block text-[10.5px] font-bold tracking-wide uppercase';

const selectClass = 'border-vms-line2 mt-0.5 w-full rounded-md border bg-white px-1.5 py-1 text-[13px] disabled:cursor-not-allowed';

/**
 * All the voters of each row, listed beside the board. A row shows the same
 * area as on the board, and its bar is measured against the first row.
 */
function Totals({ ladder }: { ladder: LadderRow[] }) {
    const first = LEVELS.indexOf(ladder[0].level);

    return (
        <aside className="border-vms-line bg-vms-soft shrink-0 rounded-lg border px-3 py-2.5 xl:w-[200px]">
            <h2 className="mb-1.5 text-xs font-bold">Total voters</h2>
            <dl className="grid grid-cols-2 gap-x-3 sm:grid-cols-5 xl:grid-cols-1">
                {LEVELS.slice(first).map((word, offset) => {
                    // The first row not chosen yet shows everything in the row above; the rows under it wait.
                    const row = ladder[offset] ?? (offset === ladder.length ? ladder[offset - 1] : null);

                    return (
                        <div key={word} className="border-vms-line border-t py-1.5">
                            <dt className={labelClass}>{LEVEL_WORDS[word]}</dt>
                            <dd className={cn('text-lg font-extrabold tabular-nums', !row && 'text-[#b3bac6]')}>
                                {row ? <CountUp value={row.total} /> : '–'}
                            </dd>
                            <dd aria-hidden="true" className="h-1.5 overflow-hidden rounded bg-[#e4e8ee]">
                                {row && row.total > 0 && (
                                    <i
                                        className="bg-vms-slate block h-full rounded transition-[width] duration-500 motion-reduce:transition-none"
                                        style={{ width: `${Math.max(2, (row.total / ladder[0].total) * 100)}%` }}
                                    />
                                )}
                            </dd>
                        </div>
                    );
                })}
            </dl>
        </aside>
    );
}

/**
 * The boss's sketch: one row for each level, from the province down to one
 * purok, each with its voters in the five levels. From the second row on, a row
 * is a list to choose from. A row waits until the one above it is chosen, and a
 * row left on "All" shows everything inside the row above. `open` gives the
 * address that shows an area.
 */
export function AreaBoard({ levels, ladder, open }: { levels: Level[]; ladder: LadderRow[]; open: (area: Area) => string }) {
    const first = LEVELS.indexOf(ladder[0].level);
    const last = LEVELS.indexOf(ladder[ladder.length - 1].level);
    // The numbers take a moment to arrive, so the board dims until they do.
    const [busy, setBusy] = useState(false);
    const show = (area: Area) =>
        router.get(open(area), {}, { preserveState: true, preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <div
            className={cn('flex flex-col gap-3 transition-opacity xl:flex-row xl:items-start', busy && 'pointer-events-none opacity-60')}
            aria-busy={busy}
        >
            <div className="min-w-0 flex-1 overflow-x-auto">
                <div style={{ '--levels': levels.length, minWidth: 170 + levels.length * 62 } as CSSProperties}>
                    <div className={cn(columns, 'mb-1.5')}>
                        <div />
                        {levels.map((level) => (
                            <div
                                key={level.value}
                                className="text-vms-ink flex items-center justify-center rounded-lg border-t-[5px] bg-white px-1 py-1.5 text-center text-[11.5px] leading-tight font-semibold"
                                style={{ borderTopColor: edge(level) }}
                            >
                                {level.label}
                            </div>
                        ))}
                    </div>

                    {LEVELS.slice(first).map((word, offset) => {
                        const at = first + offset;
                        const label = <span className={labelClass}>{LEVEL_WORDS[word]}</span>;

                        // The row the account starts from is fixed.
                        if (offset === 0) {
                            return (
                                <div key={word} className={cn(columns, 'vms-rise mb-1.5')}>
                                    <div className="border-vms-line bg-vms-soft rounded-lg border px-3 py-1.5">
                                        {label}
                                        <b className="block text-[13.5px] [overflow-wrap:anywhere]">{ladder[0].name}</b>
                                    </div>
                                    <Counts levels={levels} counts={ladder[0].counts} />
                                </div>
                            );
                        }

                        // Waiting for the row above to be chosen.
                        if (at > last + 1) {
                            return (
                                <div key={word} className={cn(columns, 'vms-rise mb-1.5')} style={{ animationDelay: `${offset * 60}ms` }}>
                                    <div className="border-vms-line rounded-lg border bg-white px-3 py-1.5 opacity-55">
                                        {label}
                                        <select disabled className={selectClass} aria-label={LEVEL_WORDS[word]}>
                                            <option>Choose a {LEVEL_WORDS[LEVELS[at - 1]].toLowerCase()} first</option>
                                        </select>
                                    </div>
                                    <EmptyCounts size={levels.length} />
                                </div>
                            );
                        }

                        const chosen = at <= last;
                        const above = ladder[offset - 1];
                        const row = chosen ? ladder[offset] : above;
                        const choices = above.choices.rows;
                        const picked = chosen ? choices.findIndex((choice) => choice.name === row.name) : -1;
                        const listed = choices.filter((choice) => choice.area !== null).length + above.choices.silent;

                        return (
                            <div key={word} className={cn(columns, 'vms-rise mb-1.5')} style={{ animationDelay: `${offset * 60}ms` }}>
                                <div
                                    className={cn(
                                        'rounded-lg border px-3 py-1.5',
                                        chosen ? 'border-vms-slate bg-white' : 'border-vms-line bg-vms-soft',
                                    )}
                                >
                                    {label}
                                    <select
                                        aria-label={LEVEL_WORDS[word]}
                                        value={picked >= 0 ? String(picked) : ''}
                                        onChange={(event) =>
                                            show(event.target.value === '' ? above.area : (choices[Number(event.target.value)].area as Area))
                                        }
                                        className={cn(selectClass, chosen && 'font-semibold')}
                                    >
                                        <option value="">
                                            All {PLURAL_WORDS[word]} ({listed})
                                        </option>
                                        {choices.map((choice, index) => (
                                            <option key={choice.name} value={index} disabled={choice.area === null}>
                                                {choice.name} ({number(choice.total)})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <Counts levels={levels} counts={row.counts} />
                            </div>
                        );
                    })}

                    <p className="text-vms-mute mt-2 text-xs">
                        The numbers on a row are for the place chosen in that row, and each percentage is a card’s share of that row. “All …” shows
                        everything inside the row above.
                        {ladder.some((row) => row.choices.silent > 0) && ' Areas with no records yet are not in the lists.'}
                    </p>
                </div>
            </div>

            <Totals ladder={ladder} />
        </div>
    );
}
