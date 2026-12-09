import { cn } from '@/lib/utils';
import { useEffect, useRef, useState, type PointerEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

export interface Group {
    name: string;
    color: string;
}

/** Voters in each color group, in the order they were set, then neutral last. */
export type Counts = number[];

export const number = (value: number) => value.toLocaleString('en-US');

export const percent = (part: number, whole: number) => (whole ? Math.round((part / whole) * 100) : 0);

export const total = (counts: Counts) => counts.reduce((sum, value) => sum + value, 0);

/** The percentage as written beside a number; a few voters never read as none. */
export const percentLabel = (part: number, whole: number) => (part && whole && percent(part, whole) === 0 ? '<1%' : `${percent(part, whole)}%`);

/** A number that counts up to its value, and on to the next one when it changes. */
export function CountUp({ value }: { value: number }) {
    const [shown, setShown] = useState(0);
    const reached = useRef(0);

    useEffect(() => {
        const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const from = reached.current;
        const started = performance.now();
        let frame = requestAnimationFrame(function step(now) {
            const progress = still ? 1 : Math.min(1, Math.max(0, (now - started) / 800));
            reached.current = Math.round(from + (value - from) * (1 - (1 - progress) ** 3));
            setShown(reached.current);

            if (progress < 1) {
                frame = requestAnimationFrame(step);
            }
        });

        return () => cancelAnimationFrame(frame);
    }, [value]);

    return <>{number(shown)}</>;
}

/** Where the pointer is while it rests on a chart. */
export function usePointer() {
    const [at, setAt] = useState<{ x: number; y: number } | null>(null);

    return {
        at,
        follow: {
            onPointerMove: (event: PointerEvent) => setAt({ x: event.clientX, y: event.clientY }),
            onPointerLeave: () => setAt(null),
        },
    };
}

/** A small box beside the pointer, kept inside the window. */
export function Tip({ at, children }: { at: { x: number; y: number }; children: ReactNode }) {
    const left = at.x > window.innerWidth - 220;
    const above = at.y > window.innerHeight - 130;

    return createPortal(
        <div
            aria-hidden="true"
            className="pointer-events-none fixed z-50"
            style={{
                left: at.x + (left ? -14 : 14),
                top: at.y + (above ? -14 : 14),
                transform: `translate(${left ? '-100%' : '0'}, ${above ? '-100%' : '0'})`,
            }}
        >
            <div className="vms-tip bg-vms-nav rounded-md px-3 py-2 text-xs whitespace-nowrap text-white shadow-lg">{children}</div>
        </div>,
        document.body,
    );
}

/** One line of a tip: the color, the name, the number and its share. */
function TipLine({ group, value, whole, faded }: { group: Group; value: number; whole: number; faded?: boolean }) {
    return (
        <div className={cn('flex items-center gap-2 py-px', faded && 'opacity-55')}>
            <i className="size-2.5 shrink-0 rounded-[2px]" style={{ background: group.color }} />
            <span>{group.name}</span>
            <b className="ml-auto pl-3 tabular-nums">{number(value)}</b>
            <span className="w-9 text-right tabular-nums">{percent(value, whole)}%</span>
        </div>
    );
}

/** One bar split in the proportion of the three groups. */
export function SplitBar({ groups, counts, delay = 0, className }: { groups: Group[]; counts: Counts; delay?: number; className?: string }) {
    const [active, setActive] = useState<number | null>(null);
    const { at, follow } = usePointer();
    const whole = total(counts) || 1;

    return (
        <span
            role="img"
            aria-label={groups.map((group, index) => `${group.name}: ${number(counts[index])}`).join(', ')}
            className={cn('group/bar -my-1.5 block py-1.5', className)}
            onPointerMove={follow.onPointerMove}
            onPointerLeave={() => {
                setActive(null);
                follow.onPointerLeave();
            }}
        >
            <span className="bg-vms-soft block h-3.5 overflow-hidden rounded-full">
                <span className="vms-grow flex h-full" style={{ animationDelay: `${delay}ms` }}>
                    {counts.map((value, index) => (
                        <i
                            key={index}
                            onPointerEnter={() => setActive(index)}
                            className="block transition-[width,opacity] duration-500 motion-reduce:transition-none"
                            style={{
                                width: `${(value / whole) * 100}%`,
                                background: groups[index].color,
                                opacity: active === null || active === index ? 1 : 0.45,
                            }}
                        />
                    ))}
                </span>
            </span>

            {at && (
                <Tip at={at}>
                    {groups.map((group, index) => (
                        <TipLine key={group.name} group={group} value={counts[index]} whole={whole} faded={active !== null && active !== index} />
                    ))}
                </Tip>
            )}
        </span>
    );
}

function Bar({ label, value, longest, whole, delay }: { label: string; value: number; longest: number; whole: number; delay: number }) {
    const { at, follow } = usePointer();

    return (
        <div
            {...follow}
            className="group/row hover:bg-vms-soft -mx-1.5 grid grid-cols-[minmax(86px,110px)_minmax(28px,1fr)_84px] items-center gap-2.5 rounded px-1.5 py-1 text-[12.5px] transition-colors"
        >
            <span>{label}</span>
            <div className="bg-vms-soft h-3 overflow-hidden rounded">
                <i
                    className="vms-grow bg-vms-slate block h-full rounded transition-[width] duration-500 motion-reduce:transition-none"
                    style={{ width: `${(value / longest) * 100}%`, animationDelay: `${delay}ms` }}
                />
            </div>
            <b className="text-right tabular-nums">
                {number(value)}
                <span className="text-vms-mute ml-1.5 text-[11.5px] font-medium">{percentLabel(value, whole)}</span>
            </b>

            {at && (
                <Tip at={at}>
                    <b className="block">{label}</b>
                    {number(value)} of {number(whole)} ({percentLabel(value, whole)})
                </Tip>
            )}
        </div>
    );
}

/** Plain horizontal bars, the longest filling the line. */
export function Bars({ rows }: { rows: { label: string; total: number }[] }) {
    const longest = Math.max(1, ...rows.map((row) => row.total));
    const whole = rows.reduce((sum, row) => sum + row.total, 0);

    return (
        <div>
            {rows.map((row, index) => (
                <Bar key={row.label} label={row.label} value={row.total} longest={longest} whole={whole} delay={index * 60} />
            ))}
        </div>
    );
}

/** How much of a whole is done. */
export function Progress({ done, whole, color }: { done: number; whole: number; color: string }) {
    const { at, follow } = usePointer();

    return (
        <div {...follow} className="group/progress -my-1 py-1">
            <div className="bg-vms-soft h-[11px] overflow-hidden rounded-full">
                <i
                    className="vms-grow block h-full transition-[width] duration-500 motion-reduce:transition-none"
                    style={{ width: `${percent(done, whole)}%`, background: color }}
                />
            </div>

            {at && (
                <Tip at={at}>
                    {number(done)} of {number(whole)} ({percent(done, whole)}%)
                </Tip>
            )}
        </div>
    );
}
