import HouseholdChart from '@/components/household-chart';
import HouseholdLinkBox from '@/components/household-link-box';
import Section, { buttonClass } from '@/components/page-section';
import PersonFigure from '@/components/person-figure';
import VisitTrail, { type Trail, type VisitChoices } from '@/components/visit-trail';
import { EditBar, editRows, type EditChoices, type VoterForm } from '@/components/voter-edit-fields';
import VmsLayout from '@/layouts/app/vms-layout';
import { relationOf, type Member } from '@/lib/household';
import { levelColor, levelOf, listUrl, recordUrl, type Level, type ListFilters, type ListSource } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, Pencil } from 'lucide-react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';

interface VoterRecord {
    uuid: string;
    code: string;
    name: string;
    lastName: string | null;
    sex: 'M' | 'F' | null;
    age: number | null;
    isVoter: boolean;
    status: string | null;
    affiliation: number | null;
    isLeader: boolean;
    visited: boolean;
    contact: string | null;
    birthdate: string | null;
    barangay: string;
    municipality: string;
    district: number | null;
    purok: string | null;
    isActiveVoter: boolean;
    usesSocialMedia: boolean;
    income: string | null;
    education: string | null;
    program: string | null;
    sectors: { value: string; label: string }[];
    consentedAt: string | null;
    visitedAt: string | null;
    form: VoterForm;
}

interface Duplicate {
    uuid: string;
    name: string;
    age: number | null;
    barangay: string;
    municipality: string;
}

interface HistoryEntry {
    id: number;
    at: string | null;
    description: string;
    by: string | null;
}

interface ListPosition {
    source: ListSource;
    filters: ListFilters;
    at: number | null;
    total: number;
    previous: string | null;
    next: string | null;
    opened: boolean;
}

interface RecordPageProps {
    record: VoterRecord;
    household: Member[];
    history: HistoryEntry[];
    trail: Trail;
    visitChoices: VisitChoices;
    levels: Level[];
    list: ListPosition;
    editChoices?: EditChoices;
    /** Set right after this person was added. */
    saved?: { uuid: string; name: string } | null;
}

const NOT_RECORDED = 'Not recorded';

const listNames: Record<ListSource, string> = { voters: 'Master List', households: 'Household', programs: 'Programs' };

const longDate = (date: string | null) =>
    date
        ? new Date(`${date}T00:00:00Z`).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric', timeZone: 'UTC' })
        : NOT_RECORDED;

const moment = (iso: string | null) =>
    iso ? new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—';

function Details({ title, rows }: { title: string; rows: [string, ReactNode][] }) {
    return (
        <Section title={title}>
            <dl>
                {rows.map(([label, value]) => (
                    <div
                        key={label}
                        className="border-vms-line grid min-h-[30px] grid-cols-[112px_minmax(0,1fr)] items-center gap-2 border-b px-2 text-[12.5px] even:bg-[#f6f8fb]"
                    >
                        <dt className="text-vms-mute">{label}</dt>
                        <dd className="font-semibold [overflow-wrap:anywhere]">{value}</dd>
                    </div>
                ))}
            </dl>
        </Section>
    );
}

function Affiliation({ level, fallback }: { level: Level | null; fallback: string | null }) {
    if (!level) {
        return <span className="text-vms-mute">{fallback ?? NOT_RECORDED}</span>;
    }

    return (
        <span className="inline-flex items-center gap-1.5">
            <i className="size-2.5 shrink-0 rounded-[2px]" style={{ background: levelColor(level) }} />
            {level.label}
        </span>
    );
}

export default function VoterRecordPage({ record, household, history, trail, visitChoices, levels, list, editChoices, saved }: RecordPageProps) {
    const [mode, setMode] = useState<'chart' | 'list'>('chart');
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState(saved ? `${saved.name} was saved and added to the Master List.` : '');
    const people = useMemo(() => new Map(household.map((member) => [member.id, member])), [household]);
    const focus = household.find((member) => member.uuid === record.uuid)!;
    const recorded = household.filter((member) => !member.isPlaceholder);
    const level = levelOf(levels, record.affiliation) ?? null;

    const [editing, setEditing] = useState(false);
    const [choices, setChoices] = useState(editChoices);
    const [removing, setRemoving] = useState<number | null>(null);
    const [linkError, setLinkError] = useState('');
    const [removals, setRemovals] = useState(0);
    const form = useForm<VoterForm>(record.form);
    const spouse = focus.spouseId === null ? null : people.get(focus.spouseId);
    const [duplicates, setDuplicates] = useState<Duplicate[]>([]);
    const renamed = ['first_name', 'middle_name', 'last_name'] as const;
    const change = (changes: Partial<VoterForm>) =>
        form.setData({ ...form.data, ...changes, ...(renamed.some((field) => field in changes) ? { different_person: false } : {}) });
    const inputs = editing && choices ? editRows(form.data, form.errors, choices, change) : null;
    const { different_person: duplicateError, ...otherErrors } = form.errors;
    const errorMessages = [...new Set(Object.values(otherErrors))];
    const first = (form.data.first_name ?? '').trim();
    const middle = (form.data.middle_name ?? '').trim();
    const last = (form.data.last_name ?? '').trim();
    const sameName = (a: string | null, b: string) => (a ?? '').trim().toLowerCase() === b.toLowerCase();
    const nameChanged = !sameName(record.form.first_name, first) || !sameName(record.form.last_name, last);

    // A name that now belongs to someone else on the list is shown while typing; saving checks again.
    useEffect(() => {
        if (!editing || !nameChanged || !first || !last) {
            setDuplicates([]);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            const search = new URLSearchParams({ first_name: first, middle_name: middle, last_name: last, except: record.uuid });

            try {
                const response = await fetch(`/voters/duplicates?${search}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });

                if (response.ok) {
                    setDuplicates((await response.json()).people);
                }
            } catch {
                // Aborted or offline.
            }
        }, 500);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [editing, nameChanged, first, middle, last, record.uuid]);

    useEffect(() => {
        if (editChoices) {
            setChoices(editChoices);
        }
    }, [editChoices]);

    const startEditing = () => {
        form.setData(record.form);
        form.clearErrors();
        setNotice('');
        setLinkError('');
        setEditing(true);

        if (!choices) {
            router.reload({ only: ['editChoices'] });
        }
    };

    const stopEditing = () => {
        setEditing(false);
        setRemoving(null);
        setLinkError('');
    };

    const save = () => {
        form.put(`/voters/${record.uuid}`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                stopEditing();
                setNotice('Changes saved.');
            },
        });
    };

    /** A direct link, or a brother or sister joined only by an unrecorded parent. */
    const removable = (member: Member) => {
        if ([focus.spouseId, focus.fatherId, focus.motherId].includes(member.id) || [member.fatherId, member.motherId].includes(focus.id)) {
            return true;
        }

        const shared = [
            focus.fatherId !== null && focus.fatherId === member.fatherId ? focus.fatherId : null,
            focus.motherId !== null && focus.motherId === member.motherId ? focus.motherId : null,
        ].filter((id): id is number => id !== null);

        return shared.length > 0 && shared.every((id) => people.get(id)?.isPlaceholder);
    };

    const remove = (member: Member) => {
        router.delete(`/voters/${record.uuid}/links/${member.uuid}`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setLinkError('');
                setRemovals((count) => count + 1);
            },
            onError: (errors) => setLinkError(errors.link ?? 'The link could not be removed.'),
            onFinish: () => setRemoving(null),
        });
    };

    const byHousehold = list.source === 'households';
    // Members share a row of the household list, so they keep its number.
    const memberUrl = (uuid: string) => recordUrl(uuid, list.filters, byHousehold ? list.at : null, list.source);

    const openMember = (member: Member) => {
        if (!editing || !form.isDirty || window.confirm('Leave without saving your changes?')) {
            router.get(memberUrl(member.uuid));
        }
    };

    const step = (uuid: string, at: number) => router.get(recordUrl(uuid, list.filters, at, list.source));

    const toggleVisit = () => {
        const visited = !record.visited;
        const query = window.location.search;

        router.post(
            `/voters/${record.uuid}/visit${query}`,
            { visited },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onSuccess: () => setNotice(visited ? 'Marked as visited.' : 'Visit removed.'),
                onError: () => setNotice(''),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <VmsLayout>
            <Head title={record.name} />

            <div className="text-vms-mute mb-2.5 flex flex-wrap items-center gap-2.5 text-[12.5px]">
                <Link href={listUrl(list.filters, list.source)} className={buttonClass}>
                    ← Back to list
                </Link>
                <span>
                    {listNames[list.source]} <b className="text-vms-ink font-semibold">/ {record.name}</b>
                </span>
                {list.opened && !editing && (
                    <div className="ml-auto flex items-center gap-2">
                        <span className="tabular-nums">
                            {list.at === null
                                ? 'Not in this filter'
                                : `${byHousehold ? 'Household' : 'Record'} ${list.at.toLocaleString('en-US')} of ${list.total.toLocaleString('en-US')}`}
                        </span>
                        <button
                            type="button"
                            className={buttonClass}
                            disabled={list.at === null || !list.previous}
                            onClick={() => step(list.previous!, list.at! - 1)}
                        >
                            ‹ Previous
                        </button>
                        <button
                            type="button"
                            className={buttonClass}
                            disabled={list.at === null || !list.next}
                            onClick={() => step(list.next!, list.at! + 1)}
                        >
                            Next ›
                        </button>
                    </div>
                )}
            </div>

            {notice && (
                <div role="status" className="border-vms-ok text-vms-ok mb-2.5 border-l-4 bg-[#e7f5ef] px-3.5 py-2 text-[12.5px] font-semibold">
                    ✓ {notice}
                </div>
            )}

            <div className="border-vms-line2 border bg-white pb-4">
                <header className="border-vms-line2 flex flex-wrap items-center gap-3.5 border-b px-4 py-3.5">
                    <PersonFigure sex={record.sex} age={record.age} className="size-12 shrink-0 rounded-full" />
                    <div className="min-w-56 flex-1">
                        <h1 className="text-[19px] font-bold">{record.name}</h1>
                        <p className="mt-0.5 flex flex-wrap gap-x-4 gap-y-1 text-[12.5px]">
                            <Affiliation level={level} fallback={record.status} />
                            {record.isVoter && (
                                <span className={cn(record.visited && 'text-vms-ok font-semibold')}>
                                    {record.visited ? '✓ Visited' : 'Not yet visited'}
                                </span>
                            )}
                            {record.isLeader && <b>Community leader</b>}
                            <span>
                                {record.barangay}, {record.municipality}
                            </span>
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {editing ? (
                            <>
                                <button
                                    type="button"
                                    onClick={save}
                                    disabled={form.processing || !choices}
                                    className={cn(buttonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                                >
                                    {form.processing ? 'Saving…' : 'Save changes'}
                                </button>
                                <button type="button" onClick={stopEditing} disabled={form.processing} className={buttonClass}>
                                    Cancel
                                </button>
                            </>
                        ) : (
                            <>
                                <button type="button" onClick={startEditing} className={buttonClass}>
                                    <Pencil className="size-3.5" />
                                    Edit
                                </button>
                                {record.isVoter && (
                                    <button
                                        type="button"
                                        onClick={toggleVisit}
                                        disabled={saving}
                                        className={cn(buttonClass, !record.visited && 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                                    >
                                        {!record.visited && <Check className="size-3.5" />}
                                        {saving ? 'Saving…' : record.visited ? 'Undo visit' : 'Mark as visited'}
                                    </button>
                                )}
                            </>
                        )}
                    </div>
                </header>

                {editing && <EditBar form={form.data} levels={levels} change={change} />}
                {editing && errorMessages.length > 0 && (
                    <div role="alert" className="border-l-4 border-red-600 bg-[#fdeceb] px-4 py-2 text-[12.5px] font-semibold text-[#b42318]">
                        {errorMessages.map((message) => (
                            <p key={message}>{message}</p>
                        ))}
                    </div>
                )}
                {editing && (duplicates.length > 0 || duplicateError) && (
                    <div
                        role="alert"
                        className="flex flex-wrap items-center gap-3 border-l-4 border-[#d99a06] bg-[#fff8e6] px-4 py-2 text-[12.5px] font-semibold text-[#7a5600]"
                    >
                        <div className="min-w-56 flex-1">
                            {duplicates.length === 0
                                ? duplicateError
                                : duplicates.map((person) => (
                                      <p key={person.uuid}>
                                          Possible duplicate: {person.name}
                                          {person.age === null ? '' : `, ${person.age},`} is already listed in {person.barangay},{' '}
                                          {person.municipality}.{' '}
                                          <a href={`/voters/${person.uuid}`} target="_blank" rel="noreferrer" className="text-blue-700 underline">
                                              Open that record
                                          </a>
                                      </p>
                                  ))}
                        </div>
                        <button
                            type="button"
                            aria-pressed={!!form.data.different_person}
                            onClick={() => form.setData({ ...form.data, different_person: !form.data.different_person })}
                            className={cn(buttonClass, form.data.different_person && 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                        >
                            {form.data.different_person ? '✓ Different person' : 'This is a different person'}
                        </button>
                    </div>
                )}
                {editing && !choices && <p className="text-vms-mute px-4 pt-3 text-[12.5px]">Opening the form…</p>}

                <div className="grid lg:grid-cols-3">
                    <Details
                        title="Personal"
                        rows={
                            inputs?.personal ?? [
                                ['Voter ID', record.code],
                                ['Contact', record.contact ?? NOT_RECORDED],
                                ['Birthdate', longDate(record.birthdate)],
                                ['Age', record.age ?? NOT_RECORDED],
                                ['Sex', record.sex === 'F' ? 'Female' : record.sex === 'M' ? 'Male' : NOT_RECORDED],
                                ['Voting status', record.isVoter ? (record.isActiveVoter ? 'Active' : 'Inactive') : 'Not a voter'],
                                ['Social media', record.usesSocialMedia ? 'Yes' : 'No'],
                            ]
                        }
                    />
                    <Details
                        title="Address"
                        rows={
                            inputs?.address ?? [
                                ['Purok', record.purok ?? NOT_RECORDED],
                                ['Barangay', record.barangay],
                                ['Municipality', record.municipality],
                                ['District', record.district ? `District ${record.district}` : NOT_RECORDED],
                                ['Province', 'Zamboanga del Sur'],
                            ]
                        }
                    />
                    <Details
                        title="Other information"
                        rows={
                            inputs?.other ?? [
                                ['Affiliation', <Affiliation level={level} fallback={record.status} />],
                                ['Income level', record.income ?? NOT_RECORDED],
                                ['Education', record.education ?? NOT_RECORDED],
                                ["Gov't program", record.program ?? NOT_RECORDED],
                                ['Sectors', record.sectors.length > 0 ? record.sectors.map((sector) => sector.label).join(', ') : 'None'],
                                ['Community leader', record.isLeader ? 'Yes' : 'No'],
                                ['Data consent', record.consentedAt ? 'Recorded' : 'Pending'],
                            ]
                        }
                    />
                </div>

                <Section
                    title="Household"
                    aside={
                        <div className="text-vms-mute flex items-center gap-2.5 text-xs">
                            {recorded.length} {recorded.length === 1 ? 'member' : 'members'}
                            <div className="border-vms-line2 flex overflow-hidden rounded border" role="group" aria-label="Household view">
                                {(['chart', 'list'] as const).map((option) => (
                                    <button
                                        key={option}
                                        type="button"
                                        aria-pressed={mode === option}
                                        onClick={() => setMode(option)}
                                        className={cn(
                                            'cursor-pointer px-3 py-0.5 capitalize',
                                            mode === option ? 'bg-vms-slate text-white' : 'text-vms-ink bg-white',
                                        )}
                                    >
                                        {option}
                                    </button>
                                ))}
                            </div>
                        </div>
                    }
                >
                    {editing && (
                        <HouseholdLinkBox
                            // Starts the box afresh after a removal, so an old "was added" message does not linger.
                            key={removals}
                            uuid={record.uuid}
                            firstName={record.form.first_name ?? record.name}
                            spouseName={spouse && !spouse.isPlaceholder ? spouse.name : null}
                            levels={levels}
                        />
                    )}
                    {linkError && (
                        <p
                            role="alert"
                            className="mt-2 border-l-4 border-red-600 bg-[#fdeceb] px-3 py-1.5 text-[12.5px] font-semibold text-[#b42318]"
                        >
                            {linkError}
                        </p>
                    )}
                    {mode === 'chart' ? (
                        <HouseholdChart people={people} focus={focus} familyName={record.lastName} levels={levels} onOpen={openMember} />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-[12.5px]">
                                <thead>
                                    <tr className="border-vms-line text-vms-mute h-[30px] border-b text-left text-[11px] uppercase">
                                        {['Name', 'Relation', 'Age', 'Affiliation', 'Visit', ''].map((label, index) => (
                                            <th key={index} className="px-2 font-semibold">
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {recorded.map((member) => {
                                        const viewing = member.id === focus.id;

                                        return (
                                            <tr
                                                key={member.id}
                                                className={cn('border-vms-line h-7 border-b whitespace-nowrap', viewing && 'bg-[#e5ebf4]')}
                                            >
                                                <td className="px-2 font-semibold">{member.name}</td>
                                                <td className="px-2">{viewing ? 'This record' : relationOf(people, focus.id, member.id)}</td>
                                                <td className="px-2 tabular-nums">{member.age ?? '—'}</td>
                                                <td className="px-2">
                                                    <Affiliation level={levelOf(levels, member.affiliation) ?? null} fallback={member.status} />
                                                </td>
                                                <td className={cn('px-2', member.visited ? 'text-vms-ok font-semibold' : 'text-vms-mute')}>
                                                    {!member.isVoter ? '—' : member.visited ? '✓ Visited' : 'For visit'}
                                                </td>
                                                <td className="px-2 text-right">
                                                    {viewing ? (
                                                        <span className="text-vms-mute">Viewing now</span>
                                                    ) : member.outside ? null : !editing ? (
                                                        <Link href={memberUrl(member.uuid)} className="font-semibold text-blue-700 hover:underline">
                                                            View
                                                        </Link>
                                                    ) : removing === member.id ? (
                                                        <span className="inline-flex gap-3">
                                                            Remove this link?
                                                            <button
                                                                type="button"
                                                                onClick={() => remove(member)}
                                                                className="cursor-pointer font-semibold text-red-700 hover:underline"
                                                            >
                                                                Yes, remove
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => setRemoving(null)}
                                                                className="text-vms-mute cursor-pointer hover:underline"
                                                            >
                                                                No
                                                            </button>
                                                        </span>
                                                    ) : (
                                                        removable(member) && (
                                                            <button
                                                                type="button"
                                                                onClick={() => setRemoving(member.id)}
                                                                className="cursor-pointer font-semibold text-red-700 hover:underline"
                                                            >
                                                                Remove
                                                            </button>
                                                        )
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Section>

                <VisitTrail uuid={record.uuid} isVoter={record.isVoter} trail={trail} choices={visitChoices} levels={levels} />

                <Section title="History">
                    {history.length === 0 ? (
                        <p className="text-vms-mute mt-2 text-[12.5px]">
                            {record.visited ? `Visited ${moment(record.visitedAt)}. No later changes.` : 'No activity yet.'}
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-[12.5px]">
                                <thead>
                                    <tr className="border-vms-line text-vms-mute h-[30px] border-b text-left text-[11px] uppercase">
                                        <th className="w-48 px-2 font-semibold">Date and time</th>
                                        <th className="px-2 font-semibold">Activity</th>
                                        <th className="w-40 px-2 font-semibold">By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {history.map((entry) => (
                                        <tr key={entry.id} className="border-vms-line h-7 border-b">
                                            <td className="px-2 whitespace-nowrap">{moment(entry.at)}</td>
                                            <td className="px-2">{entry.description}</td>
                                            <td className="px-2">{entry.by ?? '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Section>
            </div>
        </VmsLayout>
    );
}
