import { FilterSelect, listButtonClass } from '@/components/list-controls';
import VmsLayout from '@/layouts/app/vms-layout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type MouseEvent } from 'react';

interface Program {
    uuid: string;
    name: string;
    date: string;
    municipality: string;
    barangay: string;
    purok: string | null;
    joined: number;
}

interface CampaignProps {
    filters: { municipality: number | null };
    municipalities: { id: number; name: string }[];
    programs: Program[];
    saved: string | null;
}

const number = (value: number) => value.toLocaleString('en-US');

/** The date is a plain calendar day, so it must not shift with the time zone. */
const day = (date: string) => {
    const [year, month, dayOfMonth] = date.split('-').map(Number);

    return new Date(year, month - 1, dayOfMonth).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
};

const monthName = (month: string) => {
    const [year, number] = month.split('-').map(Number);

    return new Date(year, number - 1, 1).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
};

/** The programs of each month, newest month first; the server already sends them newest first. */
function byMonth(programs: Program[]): { month: string; programs: Program[] }[] {
    const groups = new Map<string, Program[]>();

    programs.forEach((program) => groups.set(program.date.slice(0, 7), [...(groups.get(program.date.slice(0, 7)) ?? []), program]));

    return [...groups].map(([month, items]) => ({ month, programs: items }));
}

export default function Campaign({ filters, municipalities, programs, saved }: CampaignProps) {
    const [loading, setLoading] = useState(false);
    const filtered = filters.municipality !== null;

    const show = (municipality: number | null) => {
        router.get('/campaign', municipality === null ? {} : { municipality }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    };

    const open = (event: MouseEvent, uuid: string) => {
        // The name is a real link, and selecting text should not leave the page.
        if (!(event.target as HTMLElement).closest('a') && !window.getSelection()?.toString()) {
            router.get(`/campaign/${uuid}`);
        }
    };

    return (
        <VmsLayout>
            <Head title="Campaign Programs" />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 className="text-lg font-bold">Campaign Programs</h1>
                    <p className="text-vms-mute text-xs">Click a program to see who joined.</p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <FilterSelect label="Municipality" value={filters.municipality} onChange={(value) => show(value === '' ? null : Number(value))}>
                        <option value="">All municipalities</option>
                        {municipalities.map((place) => (
                            <option key={place.id} value={place.id}>
                                {place.name}
                            </option>
                        ))}
                    </FilterSelect>
                    <Link href="/campaign/create" className={cn(listButtonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}>
                        + Add program
                    </Link>
                </div>
            </div>

            {saved && (
                <div role="status" className="border-vms-ok text-vms-ok mt-3 border-l-4 bg-[#e7f5ef] px-3.5 py-2 text-[12.5px] font-semibold">
                    ✓ {saved}
                </div>
            )}

            <div className={cn('mt-3 transition-opacity', loading && 'opacity-50')} aria-busy={loading}>
                {byMonth(programs).map((group) => (
                    <section key={group.month} className="border-vms-line mb-3.5 overflow-hidden rounded-lg border bg-white">
                        <h2 className="border-vms-line border-b px-4 py-2.5 text-[13px] font-semibold">{monthName(group.month)}</h2>
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-[13px]">
                                <thead>
                                    <tr className="border-vms-slate text-vms-mute h-[30px] border-b-2 text-left text-[11px] uppercase">
                                        <th className="px-2.5 font-semibold">Date</th>
                                        <th className="px-2.5 font-semibold">Program</th>
                                        <th className="px-2.5 font-semibold">Place</th>
                                        <th className="px-2.5 text-right font-semibold">Joined</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {group.programs.map((program) => (
                                        <tr
                                            key={program.uuid}
                                            onClick={(event) => open(event, program.uuid)}
                                            className="border-vms-line hover:bg-vms-soft h-9 cursor-pointer border-b last:border-b-0"
                                        >
                                            <td className="px-2.5 whitespace-nowrap tabular-nums">{day(program.date)}</td>
                                            <td className="min-w-56 px-2.5 py-1 font-semibold">
                                                <Link href={`/campaign/${program.uuid}`} className="hover:underline">
                                                    {program.name}
                                                </Link>
                                            </td>
                                            <td className="px-2.5 whitespace-nowrap">
                                                {program.purok && `Purok ${program.purok}, `}
                                                {program.barangay}, {program.municipality}
                                            </td>
                                            <td className="px-2.5 text-right font-semibold tabular-nums">{number(program.joined)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                ))}

                {programs.length === 0 && (
                    <div className="border-vms-line text-vms-mute rounded-lg border bg-white p-8 text-center text-[13px]">
                        {filtered ? (
                            <>
                                No program in this municipality.{' '}
                                <button type="button" onClick={() => show(null)} className="text-vms-ink cursor-pointer font-semibold underline">
                                    Show all municipalities
                                </button>
                            </>
                        ) : (
                            'No programs yet. Press Add program to record one.'
                        )}
                    </div>
                )}
            </div>
        </VmsLayout>
    );
}
