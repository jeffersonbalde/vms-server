import { listButtonClass } from '@/components/list-controls';
import SettingsTabs from '@/components/settings-tabs';
import VmsLayout from '@/layouts/app/vms-layout';
import { levelColor } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

interface Saved {
    slot: number;
    name: string;
    color: string;
    voters: number;
}

/** A group on the form. A new one has no slot until it is saved; the key only tells rows apart. */
type Row = { key: number; slot: number | null; name: string; color: string };

type Fields = { groups: Row[]; moves: Record<string, string> };

interface GroupsProps {
    groups: Saved[];
    palette: { value: string; name: string; hex: string }[];
    neutral: { name: string; color: string };
    nameLimit: number;
    minGroups: number;
    maxGroups: number;
}

/** Hue, saturation and lightness (hue in degrees, the others in percent) as a #rrggbb color. */
function hsl(h: number, s: number, l: number): string {
    const a = (s / 100) * Math.min(l / 100, 1 - l / 100);
    const channel = (n: number) => {
        const k = (n + h / 30) % 12;

        return Math.round(255 * (l / 100 - a * Math.max(-1, Math.min(k - 3, Math.min(9 - k, 1)))))
            .toString(16)
            .padStart(2, '0');
    };

    return `#${channel(0)}${channel(8)}${channel(4)}`;
}

const rgb = (color: string) => [1, 3, 5].map((at) => parseInt(color.slice(at, at + 2), 16));
const distance = (one: string, other: string) => Math.hypot(...rgb(one).map((value, index) => value - rgb(other)[index]));
const brightness = (color: string) => (0.2126 * rgb(color)[0] + 0.7152 * rgb(color)[1] + 0.0722 * rgb(color)[2]) / 255;
const isColor = (value: string) => /^#[0-9a-f]{6}$/i.test(value);

/** Colors too alike to tell apart on a chart, or too pale to see. */
const CLOSE = 70;

export default function VoterGroups({ groups, palette, neutral, nameLimit, minGroups, maxGroups }: GroupsProps) {
    const next = useRef(groups.length);
    const toRow = (group: { slot: number | null; name: string; color: string }): Row => ({
        key: next.current++,
        slot: group.slot,
        name: group.name,
        color: group.color,
    });
    const form = useForm<Fields>({ groups: groups.map(toRow), moves: {} });
    const [open, setOpen] = useState<number | null>(null);
    const [removing, setRemoving] = useState<number | null>(null);
    const [saved, setSaved] = useState(false);
    const errors = form.errors as Record<string, string | undefined>;
    const rows = form.data.groups;
    const colors = [...palette.map((option) => option.hex), ...[80, 155, 185, 205, 250, 280, 300, 330, 10, 45].map((hue) => hsl(hue, 70, 46))];
    const voters = (row: Row) => groups.find((group) => group.slot === row.slot)?.voters ?? 0;

    form.transform((data) => ({
        groups: data.groups.map(({ slot, name, color }) => ({ slot, name, color })),
        moves: data.moves,
    }));

    const original = JSON.stringify(groups.map(({ slot, name, color }) => ({ slot, name, color })));
    const changed = JSON.stringify(rows.map(({ slot, name, color }) => ({ slot, name, color }))) !== original;

    const change = (next: Row[], moves = form.data.moves) => {
        form.setData({ groups: next, moves });
        form.clearErrors();
        setSaved(false);
    };

    const update = (key: number, changes: Partial<Row>) => change(rows.map((row) => (row.key === key ? { ...row, ...changes } : row)));

    const add = () => {
        const used = rows.map((row) => row.color);
        const color =
            colors.find((option) => used.every((other) => distance(option, other) >= CLOSE)) ??
            colors.find((option) => !used.includes(option)) ??
            colors[0];
        const known = rows.map((row) => row.name.toLowerCase());
        const name = palette.find((option) => option.hex === color)?.name ?? `Group ${rows.length + 1}`;

        change([...rows, { key: next.current++, slot: null, name: known.includes(name.toLowerCase()) ? `Group ${rows.length + 1}` : name, color }]);
        setOpen(null);
    };

    const remove = (row: Row, to: string) => {
        const moves = Object.fromEntries(
            Object.entries(form.data.moves).map(([from, target]) => [from, target === String(row.slot) ? 'neutral' : target]),
        );

        change(
            rows.filter((other) => other.key !== row.key),
            row.slot === null ? moves : { ...moves, [row.slot]: to },
        );
        setRemoving(null);
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put('/settings/groups', {
            preserveScroll: true,
            onSuccess: () => {
                setSaved(true);
                setRemoving(null);
            },
        });
    };

    // The color list closes when anything outside it is clicked.
    const popover = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const close = (event: MouseEvent) => {
            if (popover.current && !popover.current.contains(event.target as Node)) {
                setOpen(null);
            }
        };

        document.addEventListener('mousedown', close);

        return () => document.removeEventListener('mousedown', close);
    }, []);

    // Wherever the saved data comes back, start the form from it.
    useEffect(() => {
        form.setData({ groups: groups.map(toRow), moves: {} });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [original]);

    const warning = (row: Row) => {
        const other = rows.find(
            (candidate) =>
                candidate.key !== row.key && isColor(candidate.color) && isColor(row.color) && distance(candidate.color, row.color) < CLOSE,
        );

        if (other) {
            return `Too close to ${other.name || 'another group'}: hard to tell apart on the charts.`;
        }

        if (isColor(row.color) && (brightness(row.color) > 0.82 || distance(row.color, neutral.color) < CLOSE)) {
            return 'Too light or too gray: it can look like Neutral or disappear on white.';
        }

        return null;
    };

    const levels = rows.flatMap((row) => [
        { label: `${row.name || 'Group'} Advocate`, color: row.color, leaning: false },
        { label: `${row.name || 'Group'} Supporter`, color: row.color, leaning: true },
    ]);
    // Every level as the other pages receive it, neutral last.
    const shown = [...levels, { label: neutral.name, color: neutral.color, leaning: false }].map((level, value) => ({
        value,
        group: level.label,
        ...level,
    }));
    const swatch = (row: Row) => (isColor(row.color) ? row.color : '#cccccc');

    return (
        <VmsLayout>
            <Head title="Settings" />

            <form onSubmit={save} className="max-w-3xl">
                <div>
                    <h1 className="text-lg font-bold">Settings</h1>
                    <p className="text-vms-mute text-xs">
                        Choose the groups of voters and the color that marks each one. A change applies to every page.
                    </p>
                </div>

                <SettingsTabs current="/settings/groups" />

                {saved && (
                    <div role="status" className="border-vms-ok text-vms-ok mt-3 border-l-4 bg-[#e7f5ef] px-3.5 py-2 text-[12.5px] font-semibold">
                        ✓ Saved. Every page now shows these groups.
                    </div>
                )}

                <div className="border-vms-line2 mt-3 border bg-white px-4 py-2">
                    {rows.map((row, index) => {
                        const problem =
                            errors[`groups.${index}.name`] ??
                            errors[`groups.${index}.color`] ??
                            errors[`groups.${index}.slot`] ??
                            (index === 0 ? errors.groups : undefined);
                        const note = warning(row);
                        const count = voters(row);

                        return (
                            <div key={row.key} className="border-vms-line border-b py-2.5 last:border-b-0">
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <div className="relative" ref={open === row.key ? popover : undefined}>
                                        <button
                                            type="button"
                                            aria-expanded={open === row.key}
                                            aria-label={`Color of ${row.name || 'group'}`}
                                            onClick={() => setOpen(open === row.key ? null : row.key)}
                                            className={cn(listButtonClass, 'gap-2 px-2.5')}
                                        >
                                            <i className="size-3.5 rounded-[3px]" style={{ background: swatch(row) }} />
                                            {palette.find((option) => option.hex === row.color)?.name ?? row.color.toUpperCase()} ▾
                                        </button>
                                        {open === row.key && (
                                            <div className="border-vms-line2 absolute top-9 left-0 z-10 w-[min(360px,86vw)] rounded-lg border bg-white p-2.5 shadow-lg">
                                                <div className="grid grid-cols-10 gap-1">
                                                    {colors.map((color) => (
                                                        <button
                                                            key={color}
                                                            type="button"
                                                            title={color}
                                                            aria-label={color}
                                                            aria-pressed={row.color === color}
                                                            onClick={() => {
                                                                update(row.key, { color });
                                                                setOpen(null);
                                                            }}
                                                            className={cn(
                                                                'aspect-square cursor-pointer rounded border-2',
                                                                row.color === color ? 'border-vms-ink' : 'border-transparent',
                                                            )}
                                                            style={{ background: color }}
                                                        />
                                                    ))}
                                                </div>
                                                <div className="mt-2.5 flex items-center gap-2 text-[12.5px]">
                                                    <span className="text-vms-mute">Custom</span>
                                                    <input
                                                        type="color"
                                                        aria-label="Pick any color"
                                                        value={swatch(row)}
                                                        onChange={(event) => update(row.key, { color: event.target.value })}
                                                        className="border-vms-line2 h-8 w-10 cursor-pointer rounded-md border bg-white p-0.5"
                                                    />
                                                    <input
                                                        aria-label="Color code"
                                                        value={row.color}
                                                        maxLength={7}
                                                        placeholder="#16a34a"
                                                        onChange={(event) => update(row.key, { color: event.target.value.trim().toLowerCase() })}
                                                        className="border-vms-line2 h-8 w-24 rounded-md border px-2 text-[13px]"
                                                    />
                                                </div>
                                            </div>
                                        )}
                                    </div>

                                    <input
                                        aria-label="Group name"
                                        value={row.name}
                                        onChange={(event) => update(row.key, { name: event.target.value })}
                                        maxLength={nameLimit}
                                        placeholder="Group name"
                                        autoComplete="off"
                                        aria-invalid={errors[`groups.${index}.name`] ? true : undefined}
                                        className={cn(
                                            'h-8 w-full rounded-md border px-2.5 text-[13px] sm:w-60',
                                            errors[`groups.${index}.name`] ? 'border-red-600' : 'border-vms-line2',
                                        )}
                                    />
                                    <span className="text-vms-mute flex-1 text-xs">
                                        {row.name || 'Group'} Advocate · {row.name || 'Group'} Supporter
                                    </span>
                                    {rows.length > minGroups && (
                                        <button
                                            type="button"
                                            aria-label={`Remove ${row.name || 'group'}`}
                                            onClick={() => (row.slot !== null && count > 0 ? setRemoving(row.key) : remove(row, 'neutral'))}
                                            className="text-vms-mute cursor-pointer rounded px-2 text-lg leading-none hover:bg-[#fdeceb] hover:text-[#b42318]"
                                        >
                                            ×
                                        </button>
                                    )}
                                </div>

                                {removing === row.key && (
                                    <div className="mt-2 flex flex-wrap items-center gap-2 border-l-4 border-[#d9822b] bg-[#fff4e5] px-3 py-2 text-[12.5px] text-[#9a4a08]">
                                        <span>
                                            {count.toLocaleString('en-US')} {count === 1 ? 'voter is' : 'voters are'} in {row.name}. Move them to
                                        </span>
                                        <select
                                            id={`move-${row.key}`}
                                            defaultValue="neutral"
                                            className="border-vms-line2 h-8 rounded-md border bg-white px-2 text-[13px] text-black"
                                        >
                                            <option value="neutral">{neutral.name}</option>
                                            {rows
                                                .filter((other) => other.key !== row.key && other.slot !== null)
                                                .map((other) => (
                                                    <option key={other.key} value={other.slot as number}>
                                                        {other.name}
                                                    </option>
                                                ))}
                                        </select>
                                        <button
                                            type="button"
                                            className={cn(listButtonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                                            onClick={() => remove(row, (document.getElementById(`move-${row.key}`) as HTMLSelectElement).value)}
                                        >
                                            Remove group
                                        </button>
                                        <button type="button" className={listButtonClass} onClick={() => setRemoving(null)}>
                                            Cancel
                                        </button>
                                    </div>
                                )}

                                {(note || problem) && (
                                    <p
                                        role={problem ? 'alert' : undefined}
                                        className={cn('mt-1.5 text-[12.5px]', problem ? 'font-semibold text-[#b42318]' : 'text-[#9a4a08]')}
                                    >
                                        {problem ?? note}
                                    </p>
                                )}
                            </div>
                        );
                    })}

                    <div className="flex flex-wrap items-center gap-3 py-2.5">
                        <button type="button" onClick={add} disabled={rows.length >= maxGroups} className={listButtonClass}>
                            + Add group
                        </button>
                        <span className="text-vms-mute text-xs">
                            {rows.length} of {maxGroups} groups · {neutral.name} is always gray
                        </span>
                    </div>
                </div>

                <div className="border-vms-line2 mt-3 border bg-white px-4 py-3">
                    <h2 className="text-vms-mute text-[11px] font-bold uppercase">Preview: how every page shows them</h2>
                    <ul className="mt-2 flex flex-wrap gap-x-4 gap-y-1.5 text-[12.5px]">
                        {shown.map((level, index) => (
                            <li key={index} className="flex items-center gap-1.5">
                                <i className="size-2.5 rounded-[2px]" style={{ background: levelColor(level) }} />
                                {level.label}
                            </li>
                        ))}
                    </ul>
                    <div className="mt-2.5 flex h-3.5 gap-0.5 overflow-hidden rounded-full" aria-hidden="true">
                        {shown.map((level, index) => (
                            <i key={index} className="flex-1" style={{ background: levelColor(level) }} />
                        ))}
                    </div>
                </div>

                <div className="mt-3 flex flex-wrap items-center gap-2">
                    {changed && <span className="text-vms-mute text-xs">Not saved yet</span>}
                    <button type="button" onClick={() => change(groups.map(toRow), {})} disabled={!changed} className={listButtonClass}>
                        Undo changes
                    </button>
                    <button
                        type="submit"
                        disabled={!changed || form.processing}
                        className={cn(listButtonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                    >
                        {form.processing ? 'Saving…' : 'Save changes'}
                    </button>
                </div>

                <p className="text-vms-mute mt-2.5 text-xs">
                    Changing a color or a name does not move anyone to another group. Removing a group moves its voters to the group you choose.
                </p>
            </form>
        </VmsLayout>
    );
}
