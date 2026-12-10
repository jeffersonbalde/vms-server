import { control, Row } from '@/components/form-row';
import Section, { buttonClass } from '@/components/page-section';
import VmsLayout from '@/layouts/app/vms-layout';
import { cn } from '@/lib/utils';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Program {
    uuid: string;
    name: string;
    held_on: string;
    municipality_id: number;
    barangay_id: number;
    purok: string | null;
}

interface CampaignFormProps {
    program: Program | null;
    municipalities: { id: number; name: string; barangays: { id: number; name: string }[] }[];
    /** The puroks already recorded in each barangay, offered while typing. */
    puroks: Record<string, string[]>;
}

type Fields = {
    name: string;
    held_on: string;
    municipality_id: string;
    barangay_id: string;
    purok: string;
};

/** Today as the reader's calendar shows it, in the form a date field takes. */
const today = () => new Date().toLocaleDateString('en-CA');

/** What the form starts with; an account limited to one place finds it filled in. */
function startingValues(program: Program | null, municipalities: CampaignFormProps['municipalities']): Fields {
    const municipality = municipalities.length === 1 ? municipalities[0] : null;
    const barangay = municipality?.barangays.length === 1 ? municipality.barangays[0] : null;

    return {
        name: program?.name ?? '',
        held_on: program?.held_on ?? today(),
        municipality_id: String(program?.municipality_id ?? municipality?.id ?? ''),
        barangay_id: String(program?.barangay_id ?? barangay?.id ?? ''),
        purok: program?.purok ?? '',
    };
}

export default function CampaignForm({ program, municipalities, puroks }: CampaignFormProps) {
    const form = useForm<Fields>(startingValues(program, municipalities));
    const { data, errors } = form;
    const municipality = municipalities.find((place) => String(place.id) === data.municipality_id);
    const title = program === null ? 'Add program' : 'Edit program';
    const back = program === null ? '/campaign' : `/campaign/${program.uuid}`;

    // A field stops being marked in red as soon as it is changed.
    const change = (changes: Partial<Fields>) => {
        form.setData((current) => ({ ...current, ...changes }));
        form.clearErrors(...(Object.keys(changes) as (keyof Fields)[]));
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        const options = { onError: () => window.scrollTo(0, 0) };

        if (program === null) {
            form.post('/campaign', options);
        } else {
            form.put(`/campaign/${program.uuid}`, options);
        }
    };

    return (
        <VmsLayout>
            <Head title={title} />

            <div className="text-vms-mute mb-2.5 flex flex-wrap items-center gap-2.5 text-[12.5px]">
                <Link href={back} className={buttonClass}>
                    ← Back
                </Link>
                <span>
                    Campaign Programs <b className="text-vms-ink font-semibold">/ {title}</b>
                </span>
            </div>

            {Object.keys(errors).length > 0 && (
                <div role="alert" className="mb-2.5 border-l-4 border-red-600 bg-[#fdeceb] px-3.5 py-2 text-[12.5px] font-semibold text-[#b42318]">
                    Please check the fields marked in red.
                </div>
            )}

            <form onSubmit={save} noValidate className="border-vms-line2 border bg-white pb-4">
                <header className="border-vms-line2 border-b px-4 py-3.5">
                    <h1 className="text-[19px] font-bold">{title}</h1>
                    <p className="text-vms-mute mt-0.5 text-[12.5px]">
                        Fields with <span className="text-red-600">*</span> are required
                    </p>
                </header>

                <Section title="Program">
                    <Row label="Name of the program" htmlFor="name" required error={errors.name}>
                        <input
                            id="name"
                            value={data.name}
                            onChange={(event) => change({ name: event.target.value })}
                            placeholder="Pulong-pulong with vendors"
                            maxLength={150}
                            autoComplete="off"
                            className={control}
                        />
                    </Row>
                    <Row label="Date" htmlFor="held_on" required error={errors.held_on}>
                        <input
                            id="held_on"
                            type="date"
                            value={data.held_on}
                            onChange={(event) => change({ held_on: event.target.value })}
                            className={control}
                        />
                    </Row>
                </Section>

                <Section title="Place">
                    <Row label="City or municipality" htmlFor="municipality_id" required>
                        <select
                            id="municipality_id"
                            value={data.municipality_id}
                            onChange={(event) => change({ municipality_id: event.target.value, barangay_id: '', purok: '' })}
                            className={control}
                        >
                            <option value="">Choose municipality</option>
                            {municipalities.map((place) => (
                                <option key={place.id} value={place.id}>
                                    {place.name}
                                </option>
                            ))}
                        </select>
                    </Row>
                    <Row label="Barangay" htmlFor="barangay_id" required error={errors.barangay_id}>
                        <select
                            id="barangay_id"
                            value={data.barangay_id}
                            onChange={(event) => change({ barangay_id: event.target.value, purok: '' })}
                            disabled={!municipality}
                            className={control}
                        >
                            <option value="">{municipality ? 'Choose barangay' : 'Choose municipality first'}</option>
                            {municipality?.barangays.map((barangay) => (
                                <option key={barangay.id} value={barangay.id}>
                                    {barangay.name}
                                </option>
                            ))}
                        </select>
                    </Row>
                    <Row label="Purok" htmlFor="purok" error={errors.purok}>
                        <input
                            id="purok"
                            value={data.purok}
                            onChange={(event) => change({ purok: event.target.value })}
                            list="purok-choices"
                            disabled={!data.barangay_id}
                            placeholder={data.barangay_id ? '1 or 1-A' : 'Choose barangay first'}
                            maxLength={30}
                            autoComplete="off"
                            className={control}
                        />
                        <datalist id="purok-choices">
                            {(puroks[data.barangay_id] ?? []).map((purok) => (
                                <option key={purok} value={purok} />
                            ))}
                        </datalist>
                        <p className="text-vms-mute mt-1 text-xs">Leave empty if the program is for the whole barangay.</p>
                    </Row>
                </Section>

                <div className="flex flex-wrap gap-2 px-4 pt-4">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className={cn(buttonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                    >
                        {form.processing ? 'Saving…' : program === null ? 'Add program' : 'Save changes'}
                    </button>
                    <Link href={back} className={buttonClass}>
                        Cancel
                    </Link>
                </div>
            </form>
        </VmsLayout>
    );
}
