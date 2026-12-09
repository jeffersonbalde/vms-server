import { ChoiceButtons, control, Row } from '@/components/form-row';
import Section, { buttonClass } from '@/components/page-section';
import VmsLayout from '@/layouts/app/vms-layout';
import { cn } from '@/lib/utils';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Activity {
    uuid: string;
    type: string;
    held_on: string;
    description: string;
    municipality_id: number;
    barangay_id: number;
    person_in_charge: string | null;
    attendees: number | null;
}

interface ActivityFormProps {
    activity: Activity | null;
    municipalities: { id: number; name: string; barangays: { id: number; name: string }[] }[];
}

type Fields = {
    type: string;
    held_on: string;
    description: string;
    municipality_id: string;
    barangay_id: string;
    person_in_charge: string;
    attendees: string;
};

/** Today as the reader's calendar shows it, in the form a date field takes. */
const today = () => new Date().toLocaleDateString('en-CA');

/** What the form starts with; an account limited to one place finds it filled in. */
function startingValues(activity: Activity | null, municipalities: ActivityFormProps['municipalities']): Fields {
    const municipality = municipalities.length === 1 ? municipalities[0] : null;
    const barangay = municipality?.barangays.length === 1 ? municipality.barangays[0] : null;

    return {
        type: activity?.type ?? 'ours',
        held_on: activity?.held_on ?? today(),
        description: activity?.description ?? '',
        municipality_id: String(activity?.municipality_id ?? municipality?.id ?? ''),
        barangay_id: String(activity?.barangay_id ?? barangay?.id ?? ''),
        person_in_charge: activity?.person_in_charge ?? '',
        attendees: activity?.attendees === null || activity?.attendees === undefined ? '' : String(activity.attendees),
    };
}

export default function ActivityForm({ activity, municipalities }: ActivityFormProps) {
    const form = useForm<Fields>(startingValues(activity, municipalities));
    const { data, errors } = form;
    const municipality = municipalities.find((place) => String(place.id) === data.municipality_id);
    const title = activity === null ? 'Add activity' : 'Edit activity';

    // A field stops being marked in red as soon as it is changed.
    const change = (changes: Partial<Fields>) => {
        form.setData((current) => ({ ...current, ...changes }));
        form.clearErrors(...(Object.keys(changes) as (keyof Fields)[]));
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        const options = { onError: () => window.scrollTo(0, 0) };

        if (activity === null) {
            form.post('/activities', options);
        } else {
            form.put(`/activities/${activity.uuid}`, options);
        }
    };

    return (
        <VmsLayout>
            <Head title={title} />

            <div className="text-vms-mute mb-2.5 flex flex-wrap items-center gap-2.5 text-[12.5px]">
                <Link href="/activities" className={buttonClass}>
                    ← Back to Activities
                </Link>
                <span>
                    Activities <b className="text-vms-ink font-semibold">/ {title}</b>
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

                <Section title="Activity">
                    <Row label="Type" required error={errors.type}>
                        <ChoiceButtons
                            label="Type"
                            value={data.type}
                            options={[
                                { value: 'ours', label: 'Our activity' },
                                { value: 'opponent', label: 'Opponent activity' },
                            ]}
                            onChange={(type) => change({ type })}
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
                    <Row label="Activity" htmlFor="description" required error={errors.description}>
                        <input
                            id="description"
                            value={data.description}
                            onChange={(event) => change({ description: event.target.value })}
                            placeholder="Barangay meeting"
                            maxLength={255}
                            autoComplete="off"
                            className={control}
                        />
                    </Row>
                    <Row label="Person in charge" htmlFor="person_in_charge" error={errors.person_in_charge}>
                        <input
                            id="person_in_charge"
                            value={data.person_in_charge}
                            onChange={(event) => change({ person_in_charge: event.target.value })}
                            placeholder="Optional"
                            maxLength={100}
                            autoComplete="off"
                            className={control}
                        />
                    </Row>
                    <Row label="Number of attendees" htmlFor="attendees" error={errors.attendees}>
                        <input
                            id="attendees"
                            type="number"
                            min={0}
                            value={data.attendees}
                            onChange={(event) => change({ attendees: event.target.value })}
                            placeholder="Optional"
                            className={control}
                        />
                    </Row>
                </Section>

                <Section title="Place">
                    <Row label="City or municipality" htmlFor="municipality_id" required>
                        <select
                            id="municipality_id"
                            value={data.municipality_id}
                            onChange={(event) => change({ municipality_id: event.target.value, barangay_id: '' })}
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
                            onChange={(event) => change({ barangay_id: event.target.value })}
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
                </Section>

                <div className="flex flex-wrap gap-2 px-4 pt-4">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className={cn(buttonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                    >
                        {form.processing ? 'Saving…' : activity === null ? 'Add activity' : 'Save changes'}
                    </button>
                    <Link href="/activities" className={buttonClass}>
                        Cancel
                    </Link>
                </div>
            </form>
        </VmsLayout>
    );
}
