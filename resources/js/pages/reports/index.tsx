import { FilterSelect, listButtonClass } from '@/components/list-controls';
import { useCopyRows } from '@/hooks/use-list';
import VmsLayout from '@/layouts/app/vms-layout';
import { toQuery } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, router } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { useState } from 'react';

interface Place {
    id: number;
    name: string;
}

interface Filters {
    report: string;
    municipality: number | null;
    barangay: number | null;
}

type Cell = string | number | null;

interface ReportsProps {
    filters: Filters;
    reports: { value: string; title: string; description: string; usesArea: boolean }[];
    options: { municipalities: Place[]; barangays: Place[] };
    preview: { header: string[]; rows: Cell[][]; total: number };
}

const number = (value: number) => value.toLocaleString('en-US');

const toNumber = (value: string) => (value === '' ? null : Number(value));

export default function Reports({ filters, reports, options, preview }: ReportsProps) {
    const { notice, copying, copy } = useCopyRows('/reports/copy', filters);
    const [loading, setLoading] = useState(false);
    const report = reports.find((choice) => choice.value === filters.report) ?? reports[0];
    const numeric = preview.header.map((_, column) => preview.rows.some((row) => typeof row[column] === 'number'));

    const show = (changes: Partial<Filters>) => {
        router.get('/reports', toQuery({ ...filters, ...changes }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    };

    // The official figures cannot be narrowed, so a chosen place is dropped.
    const choose = (value: string) =>
        show({ report: value, ...(reports.find((choice) => choice.value === value)?.usesArea ? {} : { municipality: null, barangay: null }) });

    return (
        <VmsLayout>
            <Head title="Reports" />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 className="text-lg font-bold">Reports</h1>
                    <p className="text-vms-mute text-xs">Choose a report, check the preview, then copy it into Excel.</p>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    <span role="status" className="text-vms-mute text-xs empty:-mr-3">
                        {notice}
                    </span>
                    <button
                        type="button"
                        className={cn(listButtonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                        onClick={copy}
                        disabled={copying || loading || preview.total === 0}
                    >
                        <Copy className="size-3.5" />
                        Copy to Excel
                    </button>
                </div>
            </div>

            <div className="border-vms-line mt-3 overflow-hidden rounded-lg border bg-white">
                <div className="flex flex-wrap items-center gap-2 p-2.5">
                    <FilterSelect label="Report" value={filters.report} onChange={choose}>
                        {reports.map((choice) => (
                            <option key={choice.value} value={choice.value}>
                                {choice.title}
                            </option>
                        ))}
                    </FilterSelect>
                    {report.usesArea && (
                        <>
                            <FilterSelect
                                label="Municipality"
                                value={filters.municipality}
                                onChange={(value) => show({ municipality: toNumber(value), barangay: null })}
                            >
                                <option value="">All municipalities</option>
                                {options.municipalities.map((place) => (
                                    <option key={place.id} value={place.id}>
                                        {place.name}
                                    </option>
                                ))}
                            </FilterSelect>
                            <FilterSelect label="Barangay" value={filters.barangay} onChange={(value) => show({ barangay: toNumber(value) })}>
                                <option value="">All barangays</option>
                                {options.barangays.map((place) => (
                                    <option key={place.id} value={place.id}>
                                        {place.name}
                                    </option>
                                ))}
                            </FilterSelect>
                        </>
                    )}
                </div>

                <p className="text-vms-mute px-2.5 pb-2 text-xs">
                    {report.description}. {number(preview.total)} {preview.total === 1 ? 'row' : 'rows'}.
                    {preview.total > preview.rows.length && ` The preview shows the first ${preview.rows.length}.`}
                </p>

                <div className={cn('overflow-x-auto transition-opacity', loading && 'opacity-50')} aria-busy={loading}>
                    <table className="w-full border-collapse text-[13px]">
                        <thead>
                            <tr className="border-vms-slate text-vms-mute h-[30px] border-b-2 text-left text-[11px] uppercase">
                                {preview.header.map((label, column) => (
                                    <th key={column} className={cn('px-2.5 font-semibold whitespace-nowrap', numeric[column] && 'text-right')}>
                                        {label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {preview.rows.map((row, index) => (
                                <tr key={index} className="border-vms-line h-7 border-b whitespace-nowrap">
                                    {row.map((cell, column) => (
                                        <td
                                            key={column}
                                            className={cn(
                                                'px-2.5',
                                                column === 0 && 'font-semibold',
                                                numeric[column] && 'text-right tabular-nums',
                                                (cell === null || cell === 0) && 'text-vms-mute',
                                            )}
                                        >
                                            {cell === null ? '—' : typeof cell === 'number' ? number(cell) : cell}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {preview.total === 0 && <div className="text-vms-mute p-8 text-center text-[13px]">Nothing to report for this area yet.</div>}
            </div>
        </VmsLayout>
    );
}
