import { ChoiceButtons, control, Row } from '@/components/form-row';
import { HouseholdMembers, ResidentSearch, type Resident } from '@/components/household-picker';
import Section, { buttonClass } from '@/components/page-section';
import { ageFrom, SectorPicker, type EditChoices } from '@/components/voter-edit-fields';
import VmsLayout from '@/layouts/app/vms-layout';
import { levelColor, type Level } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface Saved {
    uuid: string;
    name: string;
}

interface Duplicate {
    uuid: string;
    name: string;
    age: number | null;
    barangay: string;
    municipality: string;
}

interface AddVoterProps {
    levels: Level[];
    choices: EditChoices;
    saved: Saved | null;
}

type NewVoter = {
    first_name: string;
    middle_name: string;
    last_name: string;
    sex: string;
    birthdate: string;
    recorded_age: string;
    contact_number: string;
    municipality_id: string;
    barangay_id: string;
    purok: string;
    household: 'new' | 'join';
    relative_of: string;
    relation: string;
    also_child_of_spouse: boolean;
    affiliation: number | null;
    income_level: string;
    education: string;
    government_program: string;
    sectors: string[];
    uses_social_media: boolean;
    has_consent: boolean;
    different_person: boolean;
};

const blank: NewVoter = {
    first_name: '',
    middle_name: '',
    last_name: '',
    sex: '',
    birthdate: '',
    recorded_age: '',
    contact_number: '',
    municipality_id: '',
    barangay_id: '',
    purok: '',
    household: 'new',
    relative_of: '',
    relation: '',
    also_child_of_spouse: true,
    affiliation: null,
    income_level: '',
    education: '',
    government_program: '',
    sectors: [],
    uses_social_media: false,
    has_consent: false,
    different_person: false,
};

/** Relationships the new person can have, with the sex each one requires. */
const RELATIONS: [string, string, string][] = [
    ['father', 'Father', 'M'],
    ['mother', 'Mother', 'F'],
    ['spouse', 'Spouse', ''],
    ['son', 'Son', 'M'],
    ['daughter', 'Daughter', 'F'],
    ['brother', 'Brother', 'M'],
    ['sister', 'Sister', 'F'],
];

/** An account limited to one place finds it filled in already. */
function startingValues(choices: EditChoices): NewVoter {
    const municipality = choices.municipalities.length === 1 ? choices.municipalities[0] : null;
    const barangay = municipality?.barangays.length === 1 ? municipality.barangays[0] : null;

    return {
        ...blank,
        municipality_id: municipality ? String(municipality.id) : '',
        barangay_id: barangay ? String(barangay.id) : '',
        purok: choices.purok === null ? '' : String(choices.purok),
    };
}

const banner = 'mb-2.5 border-l-4 px-3.5 py-2 text-[12.5px] font-semibold';

export default function AddVoter({ levels, choices, saved }: AddVoterProps) {
    const form = useForm<NewVoter>(startingValues(choices));
    const { data } = form;
    const errors = form.errors as Partial<Record<keyof NewVoter, string>>;
    const [relative, setRelative] = useState<Resident | null>(null);
    const [duplicates, setDuplicates] = useState<Duplicate[]>([]);
    const [another, setAnother] = useState(false);

    // A field stops being marked in red as soon as it is changed.
    const change = (changes: Partial<NewVoter>) => {
        form.setData((current) => ({ ...current, ...changes }));
        form.clearErrors(...(Object.keys(changes) as (keyof NewVoter)[]));
    };
    const choose = (resident: Resident | null) => {
        setRelative(resident);
        change({ relative_of: resident?.uuid ?? '' });
    };
    const changeAddress = (changes: Partial<NewVoter>) => {
        setRelative(null);
        change({ ...changes, relative_of: '' });
    };
    const changeName = (changes: Partial<NewVoter>) => change({ ...changes, different_person: false });

    const age = data.birthdate ? ageFrom(data.birthdate) : data.recorded_age === '' ? null : Number(data.recorded_age);
    const voter = age === null || age >= 18;
    const municipality = choices.municipalities.find((place) => String(place.id) === data.municipality_id);
    const relations = RELATIONS.filter(([, , sex]) => !sex || !data.sex || sex === data.sex);
    const isChild = data.relation === 'son' || data.relation === 'daughter';
    const invalid = Object.keys(errors).filter((key) => key !== 'different_person').length;

    useEffect(() => {
        const first = data.first_name.trim();
        const last = data.last_name.trim();

        if (!first || !last) {
            setDuplicates([]);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            const search = new URLSearchParams({ first_name: first, middle_name: data.middle_name.trim(), last_name: last });

            try {
                const response = await fetch(`/voters/duplicates?${search}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });

                // Saving checks again, so a failed lookup only delays the warning.
                if (response.ok) {
                    setDuplicates((await response.json()).people);
                }
            } catch {
                // Aborted or offline.
            }
        }, 500);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [data.first_name, data.middle_name, data.last_name]);

    const save = (addAnother: boolean) => {
        setAnother(addAnother);
        form.transform((current) => ({ ...current, another: addAnother }));
        form.post('/voters', {
            preserveState: true,
            onSuccess: () => {
                if (!addAnother) {
                    return;
                }

                // The address is kept for the next person.
                setRelative(null);
                setDuplicates([]);
                form.setData((current) => ({
                    ...blank,
                    municipality_id: current.municipality_id,
                    barangay_id: current.barangay_id,
                    purok: current.purok,
                }));
            },
            onError: () => window.scrollTo(0, 0),
        });
    };

    const text = (key: 'first_name' | 'middle_name' | 'last_name' | 'contact_number', label: string, placeholder: string, required = false) => (
        <Row label={label} htmlFor={key} required={required} error={errors[key]}>
            <input
                id={key}
                value={data[key]}
                onChange={(event) => (key === 'contact_number' ? change({ [key]: event.target.value }) : changeName({ [key]: event.target.value }))}
                placeholder={placeholder}
                maxLength={key === 'contact_number' ? 30 : 255}
                autoComplete="off"
                className={control}
            />
        </Row>
    );

    const select = (key: 'income_level' | 'education' | 'government_program', label: string, options: { value: number; label: string }[]) => (
        <Row label={label} htmlFor={key} error={errors[key]}>
            <select id={key} value={data[key]} onChange={(event) => change({ [key]: event.target.value })} className={control}>
                <option value="">Not set</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </Row>
    );

    return (
        <VmsLayout>
            <Head title="Add Voter" />

            <div className="text-vms-mute mb-2.5 flex flex-wrap items-center gap-2.5 text-[12.5px]">
                <Link href="/voters" className={buttonClass}>
                    ← Back to list
                </Link>
                <span>
                    Master List <b className="text-vms-ink font-semibold">/ Add voter</b>
                </span>
            </div>

            {saved && !data.first_name && !data.last_name && (
                <div role="status" className={cn(banner, 'border-vms-ok text-vms-ok bg-[#e7f5ef]')}>
                    ✓ {saved.name} saved. You can add the next voter. The address is kept.{' '}
                    <Link href={`/voters/${saved.uuid}`} className="underline">
                        Open the record
                    </Link>
                </div>
            )}
            {invalid > 0 && (
                <div role="alert" className={cn(banner, 'border-red-600 bg-[#fdeceb] text-[#b42318]')}>
                    Please complete the fields marked in red ({invalid}).
                </div>
            )}
            {(duplicates.length > 0 || errors.different_person) && (
                <div role="alert" className={cn(banner, 'flex flex-wrap items-center gap-3 border-[#d99a06] bg-[#fff8e6] text-[#7a5600]')}>
                    <div className="min-w-56 flex-1">
                        {duplicates.length === 0
                            ? errors.different_person
                            : duplicates.map((person) => (
                                  <p key={person.uuid}>
                                      Possible duplicate: {person.name}
                                      {person.age === null ? '' : `, ${person.age},`} is already listed in {person.barangay}, {person.municipality}.{' '}
                                      <Link
                                          href={`/voters/${person.uuid}`}
                                          onBefore={() => window.confirm('Leave this form without saving?')}
                                          className="text-blue-700 underline"
                                      >
                                          Open that record
                                      </Link>
                                  </p>
                              ))}
                    </div>
                    <button
                        type="button"
                        aria-pressed={data.different_person}
                        onClick={() => {
                            change({ different_person: !data.different_person });
                        }}
                        className={cn(buttonClass, data.different_person && 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                    >
                        {data.different_person ? '✓ Different person' : 'This is a different person'}
                    </button>
                </div>
            )}

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    save(false);
                }}
                noValidate
                className="border-vms-line2 border bg-white pb-4"
            >
                <header className="border-vms-line2 border-b px-4 py-3.5">
                    <h1 className="text-[19px] font-bold">Add Voter</h1>
                    <p className="text-vms-mute mt-0.5 text-[12.5px]">
                        Fields with <span className="text-red-600">*</span> are required
                    </p>
                </header>

                <Section title="Personal">
                    {text('first_name', 'First name', 'Juan', true)}
                    {text('middle_name', 'Middle name', 'Optional')}
                    {text('last_name', 'Last name', 'Dela Cruz', true)}
                    <Row label="Sex" required error={errors.sex}>
                        <ChoiceButtons
                            label="Sex"
                            value={data.sex || null}
                            options={[
                                { value: 'M', label: 'Male' },
                                { value: 'F', label: 'Female' },
                            ]}
                            onChange={(sex) => change({ sex, relation: '' })}
                        />
                    </Row>
                    <Row label="Birthdate" htmlFor="birthdate" error={errors.birthdate}>
                        <input
                            id="birthdate"
                            type="date"
                            value={data.birthdate}
                            onChange={(event) => change({ birthdate: event.target.value, recorded_age: '' })}
                            className={control}
                        />
                    </Row>
                    {!data.birthdate && (
                        <Row label="Age" htmlFor="recorded_age" required error={errors.recorded_age}>
                            <input
                                id="recorded_age"
                                type="number"
                                min={0}
                                value={data.recorded_age}
                                onChange={(event) => change({ recorded_age: event.target.value })}
                                placeholder="If the birthdate is unknown"
                                className={control}
                            />
                        </Row>
                    )}
                    {text('contact_number', 'Contact number', '09XX XXX XXXX')}
                </Section>

                <Section title="Address">
                    <Row label="Municipality" htmlFor="municipality_id" required>
                        <select
                            id="municipality_id"
                            value={data.municipality_id}
                            onChange={(event) => changeAddress({ municipality_id: event.target.value, barangay_id: '' })}
                            className={control}
                        >
                            <option value="">Choose municipality</option>
                            {choices.municipalities.map((place) => (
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
                            onChange={(event) => changeAddress({ barangay_id: event.target.value })}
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
                    <Row label="Purok" htmlFor="purok" required error={errors.purok}>
                        <input
                            id="purok"
                            value={data.purok}
                            onChange={(event) => change({ purok: event.target.value })}
                            disabled={choices.purok !== null}
                            placeholder="1 or 1-A"
                            maxLength={30}
                            autoComplete="off"
                            className={control}
                        />
                    </Row>
                </Section>

                <Section title="Household">
                    <Row label="Household" required error={errors.household}>
                        <ChoiceButtons
                            label="Household"
                            value={data.household}
                            options={[
                                { value: 'new', label: 'New household' },
                                { value: 'join', label: 'Existing household' },
                            ]}
                            onChange={(household) => change({ household })}
                        />
                    </Row>
                    {data.household === 'join' && (
                        <>
                            <Row label="Related to" htmlFor="relative_of" required error={errors.relative_of}>
                                <ResidentSearch
                                    id="relative_of"
                                    barangayId={data.barangay_id ? Number(data.barangay_id) : null}
                                    purok={data.purok}
                                    chosen={relative}
                                    levels={levels}
                                    className={control}
                                    onChoose={choose}
                                />
                            </Row>
                            <Row label="This voter is their" htmlFor="relation" required error={errors.relation}>
                                <select
                                    id="relation"
                                    value={data.relation}
                                    onChange={(event) => change({ relation: event.target.value })}
                                    className={control}
                                >
                                    <option value="">Choose relationship</option>
                                    {relations.map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                                {isChild && relative?.spouseName && (
                                    <label className="mt-1.5 flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            checked={data.also_child_of_spouse}
                                            onChange={(event) => change({ also_child_of_spouse: event.target.checked })}
                                        />
                                        Also a child of {relative.spouseName}
                                    </label>
                                )}
                            </Row>
                            {relative && (
                                <Row label="Household members">
                                    <HouseholdMembers uuid={relative.uuid} />
                                </Row>
                            )}
                        </>
                    )}
                </Section>

                <Section title="Affiliation">
                    {voter ? (
                        <Row label="Affiliation" required wide error={errors.affiliation}>
                            <ChoiceButtons
                                label="Affiliation"
                                value={data.affiliation}
                                options={levels.map((level) => ({ value: level.value, label: level.label, color: levelColor(level) }))}
                                onChange={(affiliation) => change({ affiliation })}
                            />
                        </Row>
                    ) : (
                        <p className="text-vms-mute mt-2 text-[12.5px]">Under 18: kept for household information only, with no affiliation.</p>
                    )}
                </Section>

                <Section title="Other information">
                    {select('income_level', 'Income level', choices.incomeLevels)}
                    {select('education', 'Education', choices.educationLevels)}
                    {select('government_program', 'Government program', choices.programs)}
                    <Row label="Sectors" error={errors.sectors}>
                        <SectorPicker label="Sectors" value={data.sectors} options={choices.sectors} onChange={(sectors) => change({ sectors })} />
                    </Row>
                    <Row label="Uses social media" htmlFor="uses_social_media">
                        <select
                            id="uses_social_media"
                            value={data.uses_social_media ? '1' : '0'}
                            onChange={(event) => change({ uses_social_media: event.target.value === '1' })}
                            className={control}
                        >
                            <option value="0">No</option>
                            <option value="1">Yes</option>
                        </select>
                    </Row>
                    <Row label="Data consent" required error={errors.has_consent}>
                        <label className="flex items-center gap-2.5">
                            <input
                                type="checkbox"
                                checked={data.has_consent}
                                onChange={(event) => change({ has_consent: event.target.checked })}
                                className="size-4 shrink-0"
                            />
                            The person agreed that this information may be recorded
                        </label>
                    </Row>
                </Section>

                <div className="flex flex-wrap gap-2 px-4 pt-4 sm:pl-[198px]">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className={cn(buttonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                    >
                        {form.processing && !another ? 'Saving…' : 'Save voter'}
                    </button>
                    <button type="button" onClick={() => save(true)} disabled={form.processing} className={buttonClass}>
                        {form.processing && another ? 'Saving…' : 'Save and add another'}
                    </button>
                    <Link href="/voters" className={buttonClass}>
                        Cancel
                    </Link>
                </div>
            </form>
        </VmsLayout>
    );
}
