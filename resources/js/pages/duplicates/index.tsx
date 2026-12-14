import ConfirmDialog from '@/components/confirm-dialog';
import { FilterSelect, listButtonClass } from '@/components/list-controls';
import VmsLayout from '@/layouts/app/vms-layout';
import { levelColor, levelOf, type Level } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { Check, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

interface Member {
    uuid: string;
    name: string;
    age: number | null;
    birthdate: string | null;
    sex: 'M' | 'F' | null;
    contact: string | null;
    barangay: string;
    municipality: string;
    purok: string | null;
    affiliation: number | null;
    visited: boolean;
    linked: boolean;
}

interface Cluster {
    strength: 'birthdate' | 'barangay';
    people: Member[];
}

interface DuplicatesProps {
    filters: { municipality: number | null };
    municipalities: { id: number; name: string }[];
    levels: Level[];
    clusters: Cluster[];
    current: number;
    total: number;
    lastPage: number;
    truncated: boolean;
    canRemove: boolean;
    saved?: string | null;
}

const number = (value: number) => value.toLocaleString('en-US');

const reasons = {
    birthdate: { label: 'Same name and birthdate', hint: 'Very likely the same person', tone: 'border-l-[#c2410c] text-[#9a3412]' },
    barangay: { label: 'Same name and barangay', hint: 'Check the details', tone: 'border-l-[#a16207] text-[#854d0e]' },
};

function show(changes: { municipality?: number | null; page?: number }, filters: DuplicatesProps['filters']) {
    const query: Record<string, number> = {};
    const municipality = changes.municipality === undefined ? filters.municipality : changes.municipality;

    if (municipality !== null) {
        query.municipality = municipality;
    }

    if (changes.page && changes.page > 1) {
        query.page = changes.page;
    }

    router.get('/duplicates', query, { preserveScroll: true, replace: true });
}

export default function Duplicates({
    filters,
    municipalities,
    levels,
    clusters,
    current,
    total,
    lastPage,
    truncated,
    canRemove,
    saved,
}: DuplicatesProps) {
    const [removing, setRemoving] = useState<Member | null>(null);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    const different = (cluster: Cluster) =>
        router.post('/duplicates/dismiss', { people: cluster.people.map((person) => person.uuid) }, { preserveScroll: true });

    const remove = () => {
        if (!removing) {
            return;
        }

        router.delete(`/duplicates/${removing.uuid}`, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onError: (errors) => setProblem(Object.values(errors)[0] ?? 'This record could not be removed.'),
            onSuccess: () => setProblem(null),
            onFinish: () => {
                setBusy(false);
                setRemoving(null);
            },
        });
    };

    return (
        <VmsLayout>
            <Head title="Duplicates" />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-lg font-bold">Duplicates</h1>
                <FilterSelect
                    label="Municipality"
                    value={filters.municipality}
                    onChange={(value) => show({ municipality: value === '' ? null : Number(value) }, filters)}
                >
                    <option value="">All municipalities</option>
                    {municipalities.map((place) => (
                        <option key={place.id} value={place.id}>
                            {place.name}
                        </option>
                    ))}
                </FilterSelect>
            </div>

            <p className="text-vms-mute mt-1 max-w-3xl text-xs">
                People who may be on the list twice. Open each record to compare. If they are really two people, press &ldquo;Different people&rdquo;
                and they will not be shown together again.
                {canRemove ? ' If one is an extra copy, an administrator can remove it.' : ''}
            </p>

            {saved && (
                <p role="status" className="text-vms-ok mt-2 text-[13px] font-semibold">
                    {saved}
                </p>
            )}
            {problem && (
                <p role="alert" className="mt-2 border-l-4 border-red-600 bg-red-50 px-3 py-1.5 text-[13px] text-red-800">
                    {problem}
                </p>
            )}
            {truncated && (
                <p
                    role="alert"
                    className="mt-2 flex items-center gap-2 border-l-4 border-[#a16207] bg-amber-50 px-3 py-1.5 text-[13px] text-[#854d0e]"
                >
                    <TriangleAlert className="size-4 shrink-0" />
                    There are too many repeated names to check at once. Choose a municipality to see the rest.
                </p>
            )}

            <p className="mt-3 text-[13px] font-semibold" aria-live="polite">
                {total === 0 ? 'No possible duplicates found.' : `${number(total)} ${total === 1 ? 'group' : 'groups'} to check`}
            </p>

            <div className="mt-2 space-y-3">
                {clusters.map((cluster) => {
                    const reason = reasons[cluster.strength];

                    return (
                        <section
                            key={cluster.people.map((person) => person.uuid).join('-')}
                            className={cn('border-vms-line overflow-hidden rounded-lg border border-l-4 bg-white', reason.tone.split(' ')[0])}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                <div>
                                    <span className={cn('text-[13px] font-bold', reason.tone.split(' ')[1])}>{reason.label}</span>
                                    <span className="text-vms-mute ml-2 text-xs">{reason.hint}</span>
                                </div>
                                <button type="button" className={listButtonClass} onClick={() => different(cluster)}>
                                    <Check className="size-3.5" />
                                    Different people
                                </button>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-[13px]">
                                    <thead>
                                        <tr className="border-vms-line text-vms-mute h-[28px] border-y text-left text-[11px] uppercase">
                                            <th className="px-3 font-semibold">Name</th>
                                            <th className="px-2.5 font-semibold">Age</th>
                                            <th className="px-2.5 font-semibold">Birthdate</th>
                                            <th className="px-2.5 font-semibold">Barangay</th>
                                            <th className="px-2.5 font-semibold">Purok</th>
                                            <th className="px-2.5 font-semibold">Phone</th>
                                            <th className="px-2.5 font-semibold">Affiliation</th>
                                            {canRemove && <th className="px-2.5" />}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {cluster.people.map((person) => {
                                            const level = levelOf(levels, person.affiliation);

                                            return (
                                                <tr key={person.uuid} className="border-vms-line h-8 border-b whitespace-nowrap last:border-b-0">
                                                    <td className="px-3 font-semibold">
                                                        <Link href={`/voters/${person.uuid}`} className="hover:underline">
                                                            {person.name}
                                                        </Link>
                                                    </td>
                                                    <td className="px-2.5 tabular-nums">{person.age ?? '—'}</td>
                                                    <td className={cn('px-2.5 tabular-nums', !person.birthdate && 'text-vms-mute')}>
                                                        {person.birthdate ?? 'Not recorded'}
                                                    </td>
                                                    <td className="px-2.5">
                                                        {person.barangay}
                                                        <span className="text-vms-mute"> · {person.municipality}</span>
                                                    </td>
                                                    <td className="px-2.5">{person.purok ?? '—'}</td>
                                                    <td className={cn('px-2.5 tabular-nums', !person.contact && 'text-vms-mute')}>
                                                        {person.contact ?? 'Not recorded'}
                                                    </td>
                                                    <td className="px-2.5">
                                                        {level ? (
                                                            <span className="inline-flex items-center gap-1.5">
                                                                <i
                                                                    className="size-2.5 shrink-0 rounded-[2px]"
                                                                    style={{ background: levelColor(level) }}
                                                                />
                                                                {level.label}
                                                            </span>
                                                        ) : (
                                                            <span className="text-vms-mute">—</span>
                                                        )}
                                                    </td>
                                                    {canRemove && (
                                                        <td className="px-2.5 text-right">
                                                            <button
                                                                type="button"
                                                                className="disabled:text-vms-mute cursor-pointer text-[12.5px] font-semibold text-red-700 underline disabled:cursor-default disabled:no-underline"
                                                                disabled={person.linked}
                                                                title={
                                                                    person.linked
                                                                        ? 'Part of a family. Remove the family links on the record first.'
                                                                        : undefined
                                                                }
                                                                onClick={() => setRemoving(person)}
                                                            >
                                                                Remove
                                                            </button>
                                                        </td>
                                                    )}
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    );
                })}
            </div>

            {lastPage > 1 && (
                <nav className="mt-3 flex items-center justify-center gap-3 text-xs" aria-label="Pages">
                    <button type="button" className={listButtonClass} disabled={current <= 1} onClick={() => show({ page: current - 1 }, filters)}>
                        Previous
                    </button>
                    <span className="text-vms-mute tabular-nums">
                        Page {current} of {lastPage}
                    </span>
                    <button
                        type="button"
                        className={listButtonClass}
                        disabled={current >= lastPage}
                        onClick={() => show({ page: current + 1 }, filters)}
                    >
                        Next
                    </button>
                </nav>
            )}

            <ConfirmDialog
                open={removing !== null}
                onOpenChange={(open) => !open && setRemoving(null)}
                title="Remove this record?"
                description={
                    <>
                        {removing?.name} will be taken off the list. Their visits and notes go with them. Only do this if the other record is the same
                        person.
                    </>
                }
                confirmLabel="Remove"
                onConfirm={remove}
                processing={busy}
            />
        </VmsLayout>
    );
}
