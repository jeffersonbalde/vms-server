import Section, { buttonClass } from '@/components/page-section';
import { levelColor, levelOf, type Level } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { router, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';

export interface Trail {
    followUpOn: string | null;
    visits: { uuid: string; at: string; result: string; resultLabel: string; notes: string | null; followUpOn: string | null; by: string | null }[];
    concerns: { concern: string; label: string; notedAt: string; resolvedAt: string | null }[];
    affiliation: { at: string; by: string | null; from: number | null; to: number | null; switched: boolean }[];
}

export interface VisitChoices {
    results: { value: string; label: string }[];
    concerns: { value: string; label: string }[];
}

const moment = (iso: string) =>
    new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });

const calendarDay = (date: string) =>
    new Date(`${date}T00:00:00Z`).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' });

const today = () => new Date().toLocaleDateString('en-CA');

function LevelTag({ levels, value }: { levels: Level[]; value: number | null }) {
    const level = levelOf(levels, value);

    if (!level) {
        return <span className="text-vms-mute">No status</span>;
    }

    return (
        <span className="inline-flex items-center gap-1.5">
            <i className="size-2.5 shrink-0 rounded-[2px]" style={{ background: levelColor(level) }} />
            {level.label}
        </span>
    );
}

type VisitForm = {
    result: string;
    notes: string;
    follow_up_on: string;
    concerns: string[];
};

const blank: VisitForm = { result: 'met', notes: '', follow_up_on: '', concerns: [] };

function LogVisit({ uuid, choices, onDone }: { uuid: string; choices: VisitChoices; onDone: () => void }) {
    const form = useForm<VisitForm>(blank);
    const errors = [...new Set(Object.values(form.errors))];

    const toggle = (concern: string) =>
        form.setData(
            'concerns',
            form.data.concerns.includes(concern) ? form.data.concerns.filter((value) => value !== concern) : [...form.data.concerns, concern],
        );

    return (
        <form
            className="border-vms-line2 mt-3 grid gap-3 border bg-[#f6f8fb] p-3 text-[12.5px]"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/voters/${uuid}/visits`, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => {
                        form.reset();
                        onDone();
                    },
                });
            }}
        >
            <fieldset>
                <legend className="text-vms-mute mb-1 text-[11px] font-semibold uppercase">How did it go?</legend>
                <div className="flex flex-wrap gap-2">
                    {choices.results.map((option) => (
                        <label
                            key={option.value}
                            className={cn(
                                'border-vms-line2 flex cursor-pointer items-center gap-1.5 rounded border bg-white px-2.5 py-1',
                                form.data.result === option.value && 'border-vms-slate bg-vms-slate text-white',
                            )}
                        >
                            <input
                                type="radio"
                                name="result"
                                className="sr-only"
                                checked={form.data.result === option.value}
                                onChange={() => form.setData('result', option.value)}
                            />
                            {option.label}
                        </label>
                    ))}
                </div>
            </fieldset>

            <fieldset>
                <legend className="text-vms-mute mb-1 text-[11px] font-semibold uppercase">What does the household need? (optional)</legend>
                <div className="flex flex-wrap gap-x-4 gap-y-1.5">
                    {choices.concerns.map((option) => (
                        <label key={option.value} className="flex cursor-pointer items-center gap-1.5">
                            <input type="checkbox" checked={form.data.concerns.includes(option.value)} onChange={() => toggle(option.value)} />
                            {option.label}
                        </label>
                    ))}
                </div>
            </fieldset>

            <div className="grid gap-3 sm:grid-cols-[1fr_200px]">
                <label className="grid gap-1">
                    <span className="text-vms-mute text-[11px] font-semibold uppercase">Notes (optional)</span>
                    <textarea
                        value={form.data.notes}
                        onChange={(event) => form.setData('notes', event.target.value)}
                        rows={2}
                        maxLength={1000}
                        className="border-vms-line2 rounded border bg-white px-2 py-1.5"
                    />
                </label>
                <label className="grid content-start gap-1">
                    <span className="text-vms-mute text-[11px] font-semibold uppercase">Come back on (optional)</span>
                    <input
                        type="date"
                        min={today()}
                        value={form.data.follow_up_on}
                        onChange={(event) => form.setData('follow_up_on', event.target.value)}
                        className="border-vms-line2 h-8 rounded border bg-white px-2"
                    />
                </label>
            </div>

            {errors.length > 0 && (
                <div role="alert" className="border-l-4 border-red-600 bg-[#fdeceb] px-3 py-1.5 font-semibold text-[#b42318]">
                    {errors.map((message) => (
                        <p key={message}>{message}</p>
                    ))}
                </div>
            )}

            <div className="flex gap-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    className={cn(buttonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                >
                    {form.processing ? 'Saving…' : 'Save visit'}
                </button>
                <button type="button" onClick={onDone} disabled={form.processing} className={buttonClass}>
                    Cancel
                </button>
            </div>
        </form>
    );
}

/** The visits and needs of one person, and every time their status changed. */
export default function VisitTrail({
    uuid,
    isVoter,
    trail,
    choices,
    levels,
}: {
    uuid: string;
    isVoter: boolean;
    trail: Trail;
    choices: VisitChoices;
    levels: Level[];
}) {
    const [logging, setLogging] = useState(false);
    const open = trail.concerns.filter((concern) => !concern.resolvedAt);
    const overdue = trail.followUpOn !== null && trail.followUpOn <= today();

    const resolve = (concern: string) =>
        router.post(`/voters/${uuid}/concerns/${concern}/resolve`, {}, { preserveScroll: true, preserveState: true });

    return (
        <>
            <Section
                title="Visits and needs"
                aside={
                    isVoter && !logging ? (
                        <button type="button" onClick={() => setLogging(true)} className={cn(buttonClass, 'h-6 px-2 text-xs')}>
                            Log a visit
                        </button>
                    ) : undefined
                }
            >
                {logging && <LogVisit uuid={uuid} choices={choices} onDone={() => setLogging(false)} />}

                {trail.followUpOn && (
                    <p className={cn('mt-2.5 text-[12.5px] font-semibold', overdue ? 'text-[#b42318]' : 'text-vms-ink')}>
                        Come back on {calendarDay(trail.followUpOn)}
                        {overdue && ' — due'}
                    </p>
                )}

                <div className="mt-2.5 text-[12.5px]">
                    <p className="text-vms-mute mb-1 text-[11px] font-semibold uppercase">Needs</p>
                    {trail.concerns.length === 0 ? (
                        <p className="text-vms-mute">None noted.</p>
                    ) : (
                        <ul className="grid gap-1">
                            {trail.concerns.map((concern) => (
                                <li key={`${concern.concern}-${concern.notedAt}`} className="flex flex-wrap items-center gap-x-3">
                                    <b className={cn(concern.resolvedAt && 'text-vms-mute font-normal line-through')}>{concern.label}</b>
                                    <span className="text-vms-mute text-xs">
                                        {concern.resolvedAt ? `Resolved ${moment(concern.resolvedAt)}` : `Noted ${moment(concern.notedAt)}`}
                                    </span>
                                    {!concern.resolvedAt && (
                                        <button
                                            type="button"
                                            onClick={() => resolve(concern.concern)}
                                            className="text-vms-ok inline-flex cursor-pointer items-center gap-1 font-semibold hover:underline"
                                        >
                                            <Check className="size-3.5" /> Mark resolved
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {open.length > 0 && <span className="sr-only">{open.length} open</span>}
                </div>

                {trail.visits.length > 0 && (
                    <div className="mt-3 overflow-x-auto">
                        <table className="w-full border-collapse text-[12.5px]">
                            <thead>
                                <tr className="border-vms-line text-vms-mute h-[30px] border-b text-left text-[11px] uppercase">
                                    <th className="w-48 px-2 font-semibold">Date and time</th>
                                    <th className="w-44 px-2 font-semibold">Result</th>
                                    <th className="px-2 font-semibold">Notes</th>
                                    <th className="w-40 px-2 font-semibold">By</th>
                                </tr>
                            </thead>
                            <tbody>
                                {trail.visits.map((visit) => (
                                    <tr key={visit.uuid} className="border-vms-line h-7 border-b">
                                        <td className="px-2 whitespace-nowrap">{moment(visit.at)}</td>
                                        <td className="px-2 font-semibold">{visit.resultLabel}</td>
                                        <td className="px-2">
                                            {visit.notes ?? '—'}
                                            {visit.followUpOn && <span className="text-vms-mute"> · come back {calendarDay(visit.followUpOn)}</span>}
                                        </td>
                                        <td className="px-2">{visit.by ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {trail.visits.length === 0 && <p className="text-vms-mute mt-3 text-[12.5px]">No visit logged yet.</p>}
            </Section>

            <Section title="Status changes">
                {trail.affiliation.length === 0 ? (
                    <p className="text-vms-mute mt-2 text-[12.5px]">No change recorded yet.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full border-collapse text-[12.5px]">
                            <thead>
                                <tr className="border-vms-line text-vms-mute h-[30px] border-b text-left text-[11px] uppercase">
                                    <th className="w-48 px-2 font-semibold">Date and time</th>
                                    <th className="px-2 font-semibold">Status</th>
                                    <th className="w-40 px-2 font-semibold">By</th>
                                </tr>
                            </thead>
                            <tbody>
                                {trail.affiliation.map((change) => (
                                    <tr key={change.at + String(change.to)} className="border-vms-line h-7 border-b">
                                        <td className="px-2 whitespace-nowrap">{moment(change.at)}</td>
                                        <td className="px-2">
                                            <span className="inline-flex flex-wrap items-center gap-x-2">
                                                {change.from === null ? (
                                                    <span className="text-vms-mute">First recorded as</span>
                                                ) : (
                                                    <>
                                                        <LevelTag levels={levels} value={change.from} />
                                                        <span aria-hidden="true">→</span>
                                                    </>
                                                )}
                                                <b>
                                                    <LevelTag levels={levels} value={change.to} />
                                                </b>
                                                {change.switched && (
                                                    <span className="rounded border border-amber-600 px-1.5 text-[11px] font-semibold text-amber-700">
                                                        Switched
                                                    </span>
                                                )}
                                            </span>
                                        </td>
                                        <td className="px-2">{change.by ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Section>
        </>
    );
}
