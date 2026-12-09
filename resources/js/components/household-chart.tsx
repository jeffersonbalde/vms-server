import { layoutHousehold, relationOf, type Member, type People } from '@/lib/household';
import { levelColor, levelOf, type Level } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { useEffect, useMemo, useRef, useState, type PointerEvent as ReactPointerEvent } from 'react';

interface HouseholdChartProps {
    people: People;
    focus: Member;
    familyName: string | null;
    levels: Level[];
    onOpen: (member: Member) => void;
}

const FEMALE = (
    <>
        <path d="M-12.5 -6C-14 -25 -6 -27 0 -27S14 -25 12.5 -6C9 -3 6 -4 6 -4H-6S-9 -3 -12.5 -6Z" />
        <circle cy="-13" r="8" stroke="#fff" strokeWidth="1.6" />
        <path d="M-7.5 -1H7.5L18 21H-18Z" />
    </>
);

const MALE = (
    <>
        <circle cy="-14" r="9.5" />
        <path d="M-18 21C-18 7 -10 -1 0 -1S18 7 18 21Z" />
        <path d="M-5 0L0 9L5 0Z" fill="#fff" />
    </>
);

const clampZoom = (zoom: number) => Math.max(0.5, Math.min(3, zoom));

const toolButton = 'border-vms-line2 hover:bg-vms-soft h-7 min-w-8 cursor-pointer rounded border bg-white px-2.5 text-xs';

const nameStyle = { textAnchor: 'middle', paintOrder: 'stroke', stroke: '#fbfcfe', strokeWidth: 4 } as const;

/** The household drawn as people joined by arrows, which can be zoomed and dragged. */
export default function HouseholdChart({ people, focus, familyName, levels, onOpen }: HouseholdChartProps) {
    const layout = useMemo(() => layoutHousehold(people, focus.id), [people, focus.id]);
    const [view, setView] = useState({ zoom: 1, x: 0, y: 0 });
    const [full, setFull] = useState(false);
    const svg = useRef<SVGSVGElement>(null);
    const dragged = useRef(false);

    const width = layout.width / view.zoom;
    const height = layout.height / view.zoom;
    const viewBox = `${layout.centerX + view.x - width / 2} ${layout.centerY + view.y - height / 2} ${width} ${height}`;

    const zoomBy = (factor: number) => setView((current) => ({ ...current, zoom: clampZoom(current.zoom * factor) }));

    useEffect(() => {
        const element = svg.current;

        if (!element) {
            return;
        }

        const wheel = (event: WheelEvent) => {
            if (event.ctrlKey || full) {
                event.preventDefault();
                const factor = event.deltaY < 0 ? 1.12 : 1 / 1.12;
                setView((current) => ({ ...current, zoom: clampZoom(current.zoom * factor) }));
            }
        };
        element.addEventListener('wheel', wheel, { passive: false });

        return () => element.removeEventListener('wheel', wheel);
    }, [full]);

    useEffect(() => {
        if (!full) {
            return;
        }

        const close = (event: KeyboardEvent) => event.key === 'Escape' && setFull(false);
        window.addEventListener('keydown', close);

        return () => window.removeEventListener('keydown', close);
    }, [full]);

    const startDrag = (event: ReactPointerEvent<SVGSVGElement>) => {
        if (event.button !== 0 || !svg.current) {
            return;
        }

        const box = svg.current.getBoundingClientRect();
        const scale = Math.max(width / box.width, height / box.height);
        const start = { clientX: event.clientX, clientY: event.clientY, x: view.x, y: view.y };
        dragged.current = false;

        const move = (moving: PointerEvent) => {
            const dx = moving.clientX - start.clientX;
            const dy = moving.clientY - start.clientY;

            if (!dragged.current && Math.hypot(dx, dy) < 5) {
                return;
            }

            dragged.current = true;
            setView((current) => ({ ...current, x: start.x - dx * scale, y: start.y - dy * scale }));
        };
        const stop = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', stop);
        };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', stop);
    };

    const voters = layout.members.filter((member) => member.isVoter && !member.isPlaceholder);
    // One total for each group, in the order the levels are listed; a group is its advocate and supporter levels together.
    const totals = [...new Map(levels.map((level) => [level.group, level])).values()].map((first) => ({
        label: first.group,
        color: first.color,
        total: voters.filter((m) => levelOf(levels, m.affiliation)?.group === first.group).length,
    }));

    const person = (member: Member, index: number) => {
        const position = layout.positions.get(member.id)!;
        const viewing = member.id === focus.id;
        const level = levelOf(levels, member.affiliation) ?? null;
        const ring = level ? levelColor(level) : '#cfcac5';
        const ink = level ? (level.value === 2 ? '#8d99ab' : level.color) : '#b4afa9';
        const first = member.firstName ?? '';
        const shortName = member.isPlaceholder ? 'Parent' : first.length > 14 ? `${first.slice(0, 13)}…` : first;
        const relation = viewing ? 'Viewing' : relationOf(people, focus.id, member.id);
        const line = member.age === null ? relation : `${relation} · ${member.age}`;
        const tag = level ? level.label : (member.status ?? 'Not recorded');
        const clickable = !viewing && !member.isPlaceholder && !member.outside;
        const open = () => clickable && !dragged.current && onOpen(member);

        return (
            <g key={member.id} transform={`translate(${position.x} ${position.y})`}>
                <g
                    className={cn(
                        'household-person outline-none',
                        clickable && 'cursor-pointer [&:focus-visible_.disc]:stroke-[6] [&:hover_.disc]:stroke-[6]',
                    )}
                    style={{ animationDelay: `${index * 60}ms` }}
                    role={clickable ? 'button' : undefined}
                    tabIndex={clickable ? 0 : undefined}
                    aria-current={viewing ? 'true' : undefined}
                    aria-label={`${member.name}, ${line}, ${tag}`}
                    onClick={open}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            dragged.current = false;
                            open();
                        }
                    }}
                >
                    <title>{`${member.name}${viewing ? ' · viewing now' : clickable ? ' · click to open this record' : ''}`}</title>
                    <rect x="-64" y="-50" width="128" height="156" fill="transparent" />
                    {viewing && <circle r="46" fill="none" stroke="#2f3b4d" strokeWidth="2" strokeDasharray="4 4" />}
                    <circle className="disc" r="39" strokeWidth="3.5" style={{ fill: `color-mix(in srgb, ${ring} 15%, white)`, stroke: ring }} />
                    <g style={{ fill: ink }}>
                        {member.isPlaceholder ? (
                            <text y="10" textAnchor="middle" fontSize="30" fontWeight="700">
                                ?
                            </text>
                        ) : member.sex === 'F' ? (
                            FEMALE
                        ) : (
                            MALE
                        )}
                    </g>
                    {member.visited && (
                        <g transform="translate(28 -28)">
                            <circle r="11" fill="#12805c" stroke="#fff" strokeWidth="2" />
                            <path d="M-5 0L-1.5 4L5.5 -4" fill="none" stroke="#fff" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" />
                        </g>
                    )}
                    <text y="62" fontSize="15" fontWeight="700" fill="#1b2432" style={nameStyle}>
                        {shortName}
                    </text>
                    <text y="79" fontSize="12.5" fill="#667085" style={nameStyle}>
                        {line}
                    </text>
                    <text y="96.5" fontSize="11.5" fontWeight="600" fill="#475467" style={nameStyle}>
                        <tspan style={{ fill: ring }}>■ </tspan>
                        {tag}
                    </text>
                </g>
            </g>
        );
    };

    return (
        <div className={cn('border-vms-line2 flex flex-col border bg-white', full ? 'fixed inset-0 z-50' : 'mt-2')}>
            <div className="border-vms-line flex flex-wrap items-center justify-between gap-2 border-b px-2.5 py-1.5 text-[12.5px]">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <b>{familyName ? `${familyName} household` : 'Household'}</b>
                    {totals
                        .filter((item) => item.total > 0)
                        .map((item) => (
                            <span key={item.label} className="inline-flex items-center gap-1.5">
                                <i className="size-2.5" style={{ background: item.color }} />
                                {item.total} {item.label}
                            </span>
                        ))}
                    <span className="text-vms-mute">
                        {voters.filter((member) => member.visited).length} of {voters.length} visited
                    </span>
                </div>
                <div className="flex items-center gap-1">
                    <button type="button" className={toolButton} onClick={() => zoomBy(1 / 1.2)} aria-label="Zoom out">
                        −
                    </button>
                    <b className="min-w-11 text-center text-xs tabular-nums">{Math.round(view.zoom * 100)}%</b>
                    <button type="button" className={toolButton} onClick={() => zoomBy(1.2)} aria-label="Zoom in">
                        +
                    </button>
                    <button type="button" className={toolButton} onClick={() => setView({ zoom: 1, x: 0, y: 0 })}>
                        Fit
                    </button>
                    <button
                        type="button"
                        className={cn(toolButton, full && 'bg-vms-slate hover:bg-vms-slate text-white')}
                        onClick={() => setFull(!full)}
                    >
                        {full ? 'Close full screen' : 'Full screen'}
                    </button>
                </div>
            </div>

            <div
                className={cn(
                    'overflow-hidden bg-[#fbfcfe] bg-[radial-gradient(#d9dfea_1px,transparent_1.4px)] bg-[size:18px_18px]',
                    full && 'min-h-0 flex-1',
                )}
                style={full ? undefined : { height: Math.round(Math.min(640, Math.max(450, layout.height * 0.82))) }}
            >
                <svg
                    ref={svg}
                    viewBox={viewBox}
                    preserveAspectRatio="xMidYMid meet"
                    onPointerDown={startDrag}
                    className="block size-full cursor-grab touch-none select-none active:cursor-grabbing"
                    aria-label="Household chart"
                >
                    <defs>
                        <marker
                            id="household-arrow"
                            viewBox="0 0 10 10"
                            refX="8"
                            refY="5"
                            markerWidth="9"
                            markerHeight="9"
                            markerUnits="userSpaceOnUse"
                            orient="auto"
                        >
                            <path d="M0 0L10 5L0 10Z" fill="#8a97ac" />
                        </marker>
                    </defs>
                    {layout.links.map((link, index) => (
                        <path
                            key={index}
                            d={link.path}
                            fill="none"
                            stroke="#8a97ac"
                            strokeWidth={link.couple ? 2.5 : 2}
                            strokeLinejoin="round"
                            markerEnd={link.arrow ? 'url(#household-arrow)' : undefined}
                        />
                    ))}
                    {layout.hearts.map((heart, index) => (
                        <g key={index} transform={`translate(${heart.x} ${heart.y})`}>
                            <circle r="11" fill="#fff" stroke="#8a97ac" strokeWidth="1.5" />
                            <path d="M0 5C-9 -1 -5 -8 0 -3C5 -8 9 -1 0 5Z" fill="#e0607e" />
                        </g>
                    ))}
                    {layout.members.map(person)}
                </svg>
            </div>

            <div className="border-vms-line text-vms-mute flex flex-wrap items-center gap-x-4 gap-y-1 border-t px-2.5 py-1.5 text-[11.5px]">
                <span className="min-w-56 flex-1">
                    {layout.members.length > 1
                        ? 'Click a person to open the record. Drag to move. Zoom with − and +, or Ctrl + scroll.'
                        : 'No household members linked yet.'}
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <i className="bg-vms-ok size-2.5 rounded-full" />
                    Visited
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <i className="border-vms-slate size-3 rounded-full border-2 border-dashed" />
                    Viewing now
                </span>
            </div>
        </div>
    );
}
