import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

export const control = 'border-vms-line2 h-8 w-full rounded border bg-white px-2.5 text-[13px] disabled:bg-vms-soft disabled:text-vms-mute';

/** One labelled line of a form page. */
export function Row({
    label,
    htmlFor,
    required,
    error,
    wide,
    children,
}: {
    label: string;
    htmlFor?: string;
    required?: boolean;
    error?: string;
    /** Lets the control use the whole line, with any error under it. */
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'border-vms-line grid min-h-[42px] items-center gap-1 border-b px-2 py-1.5 text-[12.5px] sm:gap-x-3.5',
                wide ? 'sm:grid-cols-[160px_minmax(0,1fr)]' : 'sm:grid-cols-[160px_minmax(0,430px)_minmax(0,1fr)]',
                error && 'bg-[#fff6f5] [&_[aria-pressed=false]]:border-red-600 [&_input]:border-red-600 [&_select]:border-red-600',
            )}
        >
            <label htmlFor={htmlFor} className="text-vms-mute font-medium">
                {label} {required && <i className="text-red-600 not-italic">*</i>}
            </label>
            <div className="min-w-0">{children}</div>
            {error && <em className={cn('text-xs text-[#b42318] not-italic', wide && 'sm:col-start-2')}>{error}</em>}
        </div>
    );
}

/** A short list of choices shown as buttons, all visible at once. */
export function ChoiceButtons<T extends string | number>({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: T | null;
    options: { value: T; label: string; color?: string }[];
    onChange: (value: T) => void;
}) {
    return (
        <div role="group" aria-label={label} className="flex flex-wrap gap-1.5">
            {options.map((option) => {
                const on = value === option.value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={on}
                        onClick={() => onChange(option.value)}
                        className={cn(
                            'inline-flex h-8 cursor-pointer items-center gap-1.5 rounded border px-3 text-[12.5px]',
                            on ? 'border-vms-slate bg-vms-slate font-semibold text-white' : 'border-vms-line2 hover:bg-vms-soft bg-white',
                        )}
                    >
                        {option.color && (
                            <i className={cn('size-2.5 rounded-[2px]', on && 'ring-1 ring-white')} style={{ background: option.color }} />
                        )}
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}
