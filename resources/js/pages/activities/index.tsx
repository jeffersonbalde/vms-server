import { FilterSelect, listButtonClass, Pager } from '@/components/list-controls';
import VmsLayout from '@/layouts/app/vms-layout';
import { toQuery } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type MouseEvent } from 'react';

interface Activity {
    uuid: string;
    date: string;
    isOpponent: boolean;
    description: string;
    municipality: string;
    barangay: string;
    personInCharge: string | null;
    attendees: number | null;
}

interface Filters {
    type: string | null;
    municipality: number | null;
    per_page: string;
    page: number;
}

interface ActivitiesProps {
    filters: Filters;
    municipalities: { id: number; name: string }[];
    activities: { rows: Activity[]; total: number; from: number; to: number; lastPage: number };
    saved: string | null;
}

const number = (value: number) => value.toLocaleString('en-US');

/** The date is a plain calendar day, so it must not shift with the time zone. */
const day = (date: string) => {
    const [year, month, dayOfMonth] = date.split('-').map(Number);

    return new Date(year, month - 1, dayOfMonth).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
};

const headings = ['Date', 'Type', 'Activity', 'City or municipality', 'Barangay', 'Person in charge', 'Attendees'];

export default function Activities({ filters, municipalities, activities, saved }: ActivitiesProps) {
    const [loading, setLoading] = useState(false);
    const filtered = filters.type !== null || filters.municipality !== null;

    const show = (changes: Partial<Filters>) => {
        router.get('/activities', toQuery({ ...filters, page: 1, ...changes }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    };

    const clear = () => show({ type: null, municipality: null });

    const open = (event: MouseEvent, uuid: string) => {
        // The activity is a real link, and selecting text should not leave the page.
        if (!(event.target as HTMLElement).closest('a') && !window.getSelection()?.toString()) {
            router.get(`/activities/${uuid}/edit`);
        }
    };

    return (
        <VmsLayout>
            <Head title="Activities" />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 className="text-lg font-bold">Activities</h1>
                    <p className="text-vms-mute text-xs">Campaign activities, newest first. Click a row to change it.</p>
                </div>
                <Link href="/activities/create" className={cn(listButtonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}>
                    + Add activity
                </Link>
            </div>

            {saved && (
                <div role="status" className="border-vms-ok text-vms-ok mt-3 border-l-4 bg-[#e7f5ef] px-3.5 py-2 text-[12.5px] font-semibold">
                    ✓ {saved}
                </div>
            )}

            <div className="border-vms-line mt-3 overflow-hidden rounded-lg border bg-white">
                <div className="flex flex-wrap items-center gap-2 p-2.5">
                    <FilterSelect label="Type" value={filters.type} onChange={(value) => show({ type: value === '' ? null : value })}>
                        <option value="">All types</option>
                        <option value="ours">Our activities</option>
                        <option value="opponent">Opponent activities</option>
                    </FilterSelect>
                    <FilterSelect
                        label="Municipality"
                        value={filters.municipality}
                        onChange={(value) => show({ municipality: value === '' ? null : Number(value) })}
                    >
                        <option value="">All municipalities</option>
                        {municipalities.map((place) => (
                            <option key={place.id} value={place.id}>
                                {place.name}
                            </option>
                        ))}
                    </FilterSelect>
                </div>

                <div className="text-vms-mute flex flex-wrap items-center gap-x-3 gap-y-1 px-2.5 pb-2 text-xs">
                    <span>
                        {number(activities.total)} {activities.total === 1 ? 'activity' : 'activities'}
                        {filtered && ' found'}
                    </span>
                    {filtered && (
                        <button type="button" onClick={clear} className="text-vms-ink cursor-pointer font-semibold underline">
                            Clear filters
                        </button>
                    )}
                </div>

                <div className={cn('overflow-x-auto transition-opacity', loading && 'opacity-50')} aria-busy={loading}>
                    <table className="w-full border-collapse text-[13px]">
                        <thead>
                            <tr className="border-vms-slate text-vms-mute h-[30px] border-b-2 text-left text-[11px] uppercase">
                                {headings.map((heading) => (
                                    <th
                                        key={heading}
                                        className={cn('px-2.5 font-semibold whitespace-nowrap', heading === 'Attendees' && 'text-right')}
                                    >
                                        {heading}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {activities.rows.map((activity) => (
                                <tr
                                    key={activity.uuid}
                                    onClick={(event) => open(event, activity.uuid)}
                                    className="border-vms-line hover:bg-vms-soft h-8 cursor-pointer border-b"
                                >
                                    <td className="px-2.5 whitespace-nowrap tabular-nums">{day(activity.date)}</td>
                                    <td className="px-2.5 whitespace-nowrap">
                                        <span
                                            className={cn(
                                                'rounded border px-1.5 py-0.5 text-[11px] font-semibold',
                                                activity.isOpponent ? 'border-vms-line2 text-vms-mute' : 'border-vms-slate bg-vms-slate text-white',
                                            )}
                                        >
                                            {activity.isOpponent ? 'Opponent' : 'Ours'}
                                        </span>
                                    </td>
                                    <td className="min-w-56 px-2.5 py-1 font-semibold">
                                        <Link href={`/activities/${activity.uuid}/edit`} className="hover:underline">
                                            {activity.description}
                                        </Link>
                                    </td>
                                    <td className="px-2.5 whitespace-nowrap">{activity.municipality}</td>
                                    <td className="px-2.5 whitespace-nowrap">{activity.barangay}</td>
                                    <td className="px-2.5 whitespace-nowrap">
                                        {activity.personInCharge ?? <span className="text-vms-mute">—</span>}
                                    </td>
                                    <td className="px-2.5 text-right tabular-nums">
                                        {activity.attendees === null ? <span className="text-vms-mute">—</span> : number(activity.attendees)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {activities.total === 0 && (
                    <div className="text-vms-mute p-8 text-center text-[13px]">
                        {filtered ? (
                            <>
                                No activity matches these filters.{' '}
                                <button type="button" onClick={clear} className="text-vms-ink cursor-pointer font-semibold underline">
                                    Clear all filters
                                </button>
                            </>
                        ) : (
                            'No activities recorded yet. Press Add activity to record one.'
                        )}
                    </div>
                )}

                {activities.total > 0 && <Pager filters={filters} shown={activities} onChange={show} />}
            </div>
        </VmsLayout>
    );
}
