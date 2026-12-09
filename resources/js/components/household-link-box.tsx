import { levelColor, levelOf, type Level } from '@/lib/master-list';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface Suggestion {
    uuid: string;
    name: string;
    age: number | null;
    barangay: string;
    purok: string | null;
    affiliation: number | null;
}

interface LinkBoxProps {
    uuid: string;
    firstName: string;
    /** The recorded spouse, who can also be the other parent of a child. */
    spouseName: string | null;
    levels: Level[];
}

const RELATIONS = ['father', 'mother', 'spouse', 'son', 'daughter', 'brother', 'sister'];

const capitalize = (word: string) => word.charAt(0).toUpperCase() + word.slice(1);

const field = 'border-vms-line2 h-8 rounded border bg-white px-2 text-[13px] font-normal';

/** Connects someone who is already on the list to the person being edited. */
export default function HouseholdLinkBox({ uuid, firstName, spouseName, levels }: LinkBoxProps) {
    const [relation, setRelation] = useState('');
    const [query, setQuery] = useState('');
    const [both, setBoth] = useState(true);
    const [suggestions, setSuggestions] = useState<Suggestion[] | null>(null);
    const [message, setMessage] = useState<{ ok: boolean; text: string } | null>(null);
    const [saving, setSaving] = useState(false);
    const ready = relation !== '' && query.trim().length >= 2;
    const child = relation === 'son' || relation === 'daughter';

    useEffect(() => {
        setSuggestions(null);

        if (!ready) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            try {
                const search = new URLSearchParams({ relation, q: query.trim() });
                const response = await fetch(`/voters/${uuid}/relatives?${search}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });

                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                setSuggestions((await response.json()).people);
            } catch {
                if (!controller.signal.aborted) {
                    setMessage({ ok: false, text: 'Searching failed. Reload the page and try again.' });
                }
            }
        }, 300);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [uuid, relation, query, ready]);

    const add = (person: Suggestion) => {
        router.post(
            `/voters/${uuid}/links`,
            { relative: person.uuid, relation, also_child_of_spouse: child && both },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onSuccess: () => {
                    setMessage({ ok: true, text: `${person.name} was added as ${relation}.` });
                    setQuery('');
                },
                onError: (errors) => setMessage({ ok: false, text: errors.link ?? 'The link could not be saved.' }),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <div className="border-vms-line2 bg-vms-soft mt-2 border p-3 text-[12.5px]">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <b>Add someone who is already on the list</b>
                <span className="text-vms-mute text-xs">Saved as soon as you add. To remove a link, switch to List.</span>
            </div>

            <div className="mt-2 flex flex-wrap items-end gap-2.5">
                <label className="flex flex-col gap-1 font-medium">
                    This person is {firstName}'s
                    <select
                        value={relation}
                        onChange={(event) => {
                            setRelation(event.target.value);
                            setMessage(null);
                        }}
                        className={`${field} w-52`}
                    >
                        <option value="">Choose relationship</option>
                        {RELATIONS.map((option) => (
                            <option key={option} value={option}>
                                {capitalize(option)}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="flex min-w-48 flex-1 flex-col gap-1 font-medium">
                    Name
                    <input
                        type="search"
                        value={query}
                        onChange={(event) => {
                            setQuery(event.target.value);
                            setMessage(null);
                        }}
                        placeholder="Type a name"
                        autoComplete="off"
                        maxLength={100}
                        className={field}
                    />
                </label>
            </div>

            {child && spouseName && (
                <label className="mt-2 flex items-center gap-2">
                    <input type="checkbox" checked={both} onChange={(event) => setBoth(event.target.checked)} />
                    Also a child of {spouseName}
                </label>
            )}

            {message && (
                <div
                    role={message.ok ? 'status' : 'alert'}
                    className={`mt-2 border-l-4 px-3 py-1.5 font-semibold ${message.ok ? 'border-vms-ok text-vms-ok bg-[#e7f5ef]' : 'border-red-600 bg-[#fdeceb] text-[#b42318]'}`}
                >
                    {message.text}
                </div>
            )}

            {!ready ? (
                <p className="text-vms-mute mt-2 text-xs">
                    {relation ? 'Type at least 2 letters of the name.' : 'Choose the relationship, then type the name.'}
                </p>
            ) : suggestions === null ? (
                <p className="text-vms-mute mt-2 text-xs">Searching…</p>
            ) : suggestions.length === 0 ? (
                <p className="text-vms-mute mt-2 text-xs">
                    No matching record. For someone not on the list yet, use + Add voter and choose Existing household.
                </p>
            ) : (
                <div className="border-vms-line mt-2 overflow-x-auto border bg-white">
                    <table className="w-full border-collapse">
                        <tbody>
                            {suggestions.map((person) => {
                                const level = levelOf(levels, person.affiliation) ?? null;

                                return (
                                    <tr key={person.uuid} className="border-vms-line h-9 border-b whitespace-nowrap last:border-b-0">
                                        <td className="px-2 font-semibold">{person.name}</td>
                                        <td className="px-2 tabular-nums">{person.age ?? '—'}</td>
                                        <td className="px-2">
                                            {person.barangay}
                                            {person.purok ? `, Purok ${person.purok}` : ''}
                                        </td>
                                        <td className="px-2">
                                            {level && (
                                                <span className="inline-flex items-center gap-1.5">
                                                    <i className="size-2.5 rounded-[2px]" style={{ background: levelColor(level) }} />
                                                    {level.label}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-2 text-right">
                                            <button
                                                type="button"
                                                disabled={saving}
                                                onClick={() => add(person)}
                                                className="bg-vms-slate h-7 cursor-pointer rounded px-3 text-xs text-white disabled:opacity-40"
                                            >
                                                Add as {relation}
                                            </button>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
