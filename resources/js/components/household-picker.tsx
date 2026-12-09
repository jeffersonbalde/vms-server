import PersonFigure from '@/components/person-figure';
import { relationOf, type Member } from '@/lib/household';
import { levelColor, levelOf, type Level } from '@/lib/master-list';
import { useEffect, useState } from 'react';

export interface Resident {
    uuid: string;
    name: string;
    age: number | null;
    purok: string | null;
    affiliation: number | null;
    spouseName: string | null;
}

async function getJson<T>(url: string, signal: AbortSignal): Promise<T> {
    const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal });

    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return response.json();
}

interface ResidentSearchProps {
    id: string;
    barangayId: number | null;
    purok: string;
    chosen: Resident | null;
    levels: Level[];
    className: string;
    onChoose: (resident: Resident | null) => void;
}

/** Finds someone in the chosen barangay whose household the new person joins. */
export function ResidentSearch({ id, barangayId, purok, chosen, levels, className, onChoose }: ResidentSearchProps) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Resident[] | null>(null);
    const [failed, setFailed] = useState(false);
    const ready = barangayId !== null && query.trim().length >= 2;

    useEffect(() => {
        setResults(null);
        setFailed(false);

        if (!ready) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            const search = new URLSearchParams({ barangay_id: String(barangayId), purok, q: query.trim() });

            try {
                setResults((await getJson<{ people: Resident[] }>(`/voters/residents?${search}`, controller.signal)).people);
            } catch {
                if (!controller.signal.aborted) {
                    setFailed(true);
                }
            }
        }, 300);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [barangayId, purok, query, ready]);

    if (chosen) {
        return (
            <div className="flex flex-wrap items-center gap-3">
                <b>{chosen.name}</b>
                {chosen.purok !== null && <span className="text-vms-mute">Purok {chosen.purok}</span>}
                <button type="button" onClick={() => onChoose(null)} className="cursor-pointer font-semibold text-blue-700 hover:underline">
                    Change
                </button>
            </div>
        );
    }

    return (
        <>
            <input
                id={id}
                type="search"
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                onKeyDown={(event) => event.key === 'Enter' && event.preventDefault()}
                disabled={barangayId === null}
                placeholder={barangayId === null ? 'Choose the barangay first' : 'Type the name of a household member'}
                autoComplete="off"
                maxLength={100}
                className={className}
            />
            {ready && (
                <div className="mt-1.5 text-xs">
                    {failed ? (
                        <p className="text-[#b42318]">Searching failed. Reload the page and try again.</p>
                    ) : results === null ? (
                        <p className="text-vms-mute">Searching…</p>
                    ) : results.length === 0 ? (
                        <p className="text-vms-mute">No one by that name is listed in this barangay.</p>
                    ) : (
                        <ul className="border-vms-line border bg-white">
                            {results.map((person) => {
                                const level = levelOf(levels, person.affiliation) ?? null;

                                return (
                                    <li key={person.uuid} className="border-vms-line border-b last:border-b-0">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setQuery('');
                                                onChoose(person);
                                            }}
                                            className="hover:bg-vms-soft flex w-full cursor-pointer flex-wrap items-center gap-x-3 px-2 py-1.5 text-left text-[12.5px]"
                                        >
                                            <b>{person.name}</b>
                                            <span>{person.age ?? '—'}</span>
                                            {person.purok !== null && <span>Purok {person.purok}</span>}
                                            {level && (
                                                <span className="ml-auto inline-flex items-center gap-1.5">
                                                    <i className="size-2.5 rounded-[2px]" style={{ background: levelColor(level) }} />
                                                    {level.label}
                                                </span>
                                            )}
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            )}
        </>
    );
}

/** Who is already in the household being joined, so the reader can be sure it is the right one. */
export function HouseholdMembers({ uuid }: { uuid: string }) {
    const [members, setMembers] = useState<Member[] | null>(null);

    useEffect(() => {
        const controller = new AbortController();
        setMembers(null);
        getJson<{ members: Member[] }>(`/voters/${uuid}/household`, controller.signal)
            .then((data) => setMembers(data.members))
            .catch(() => !controller.signal.aborted && setMembers([]));

        return () => controller.abort();
    }, [uuid]);

    if (members === null) {
        return <p className="text-vms-mute text-xs">Loading…</p>;
    }

    const people = new Map(members.map((member) => [member.id, member]));
    const chosen = members.find((member) => member.uuid === uuid);

    return (
        <div className="flex flex-col gap-1.5">
            {chosen &&
                members
                    .filter((member) => !member.isPlaceholder)
                    .map((member) => (
                        <div key={member.id} className="flex items-center gap-2">
                            <PersonFigure sex={member.sex} age={member.age} className="size-7 shrink-0 rounded-full" />
                            <b>{member.name}</b>
                            <small className="text-vms-mute text-xs">
                                {member.id === chosen.id ? 'Chosen' : relationOf(people, chosen.id, member.id)}
                                {member.age === null ? '' : ` · ${member.age}`}
                            </small>
                        </div>
                    ))}
        </div>
    );
}
