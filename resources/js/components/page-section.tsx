import { type ReactNode } from 'react';

export const buttonClass =
    'border-vms-line2 hover:bg-vms-soft inline-flex h-8 cursor-pointer items-center justify-center gap-1.5 rounded border bg-white px-3 text-[13px] text-vms-ink disabled:cursor-default disabled:opacity-40';

/** A flat block of a record page: a heading over a dark rule. */
export default function Section({ title, aside, children }: { title: string; aside?: ReactNode; children: ReactNode }) {
    return (
        <section className="min-w-0 px-4 pt-4">
            <div className="border-vms-slate flex items-end justify-between gap-2 border-b-2 pb-1.5">
                <h2 className="text-[13px] font-bold">{title}</h2>
                {aside}
            </div>
            {children}
        </section>
    );
}
