import { type Level } from '@/lib/master-list';
import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

export type VoterForm = {
    first_name: string | null;
    middle_name: string | null;
    last_name: string | null;
    sex: string | null;
    birthdate: string | null;
    recorded_age: number | string | null;
    contact_number: string | null;
    municipality_id: number;
    barangay_id: number | null;
    purok: string | null;
    income_level: number | null;
    education: number | null;
    government_program: number | null;
    sectors: string[];
    affiliation: number | null;
    is_active_voter: boolean;
    uses_social_media: boolean;
    is_leader: boolean;
    has_consent: boolean;
    is_deceased: boolean;
    /** Sent once the user confirms that a name already on the list is someone else. */
    different_person?: boolean;
};

interface Choice {
    value: number;
    label: string;
}

export interface EditChoices {
    /** The only purok the account may record people in, when there is one. */
    purok: string | null;
    municipalities: { id: number; name: string; district: number | null; barangays: { id: number; name: string }[] }[];
    incomeLevels: Choice[];
    educationLevels: Choice[];
    programs: Choice[];
    sectors: { value: string; label: string }[];
}

export type Errors = Partial<Record<keyof VoterForm, string>>;

type Change = (changes: Partial<VoterForm>) => void;

export function ageFrom(birthdate: string): number {
    const born = new Date(`${birthdate}T00:00:00`);
    const today = new Date();
    const beforeBirthday = today.getMonth() < born.getMonth() || (today.getMonth() === born.getMonth() && today.getDate() < born.getDate());

    return today.getFullYear() - born.getFullYear() - (beforeBirthday ? 1 : 0);
}

/** Whether the person would count as a voter with what is typed so far. */
export function wouldVote(form: VoterForm): boolean {
    const age = form.birthdate ? ageFrom(form.birthdate) : form.recorded_age === null || form.recorded_age === '' ? null : Number(form.recorded_age);

    return !form.is_deceased && (age === null || age >= 18);
}

const control = 'h-[26px] w-full rounded border bg-white px-1.5 text-[12.5px] font-normal disabled:bg-vms-soft disabled:text-vms-mute';

const border = (error?: string) => (error ? 'border-red-600' : 'border-vms-line2');

function Input({
    label,
    value,
    error,
    onChange,
    type = 'text',
    disabled,
    maxLength,
}: {
    label: string;
    value: string | number | null;
    error?: string;
    onChange: (value: string) => void;
    type?: 'text' | 'date' | 'number';
    disabled?: boolean;
    maxLength?: number;
}) {
    return (
        <input
            type={type}
            aria-label={label}
            aria-invalid={error ? true : undefined}
            value={value ?? ''}
            onChange={(event) => onChange(event.target.value)}
            disabled={disabled}
            maxLength={maxLength}
            min={type === 'number' ? 0 : undefined}
            className={cn(control, border(error))}
        />
    );
}

function Select({
    label,
    value,
    error,
    onChange,
    children,
}: {
    label: string;
    value: string | number | null;
    error?: string;
    onChange: (value: string) => void;
    children: ReactNode;
}) {
    return (
        <select
            aria-label={label}
            aria-invalid={error ? true : undefined}
            value={value ?? ''}
            onChange={(event) => onChange(event.target.value)}
            className={cn(control, border(error))}
        >
            {children}
        </select>
    );
}

const optionalNumber = (value: string) => (value === '' ? null : Number(value));

function YesNo({
    label,
    value,
    onChange,
    yes = 'Yes',
    no = 'No',
}: {
    label: string;
    value: boolean;
    onChange: (value: boolean) => void;
    yes?: string;
    no?: string;
}) {
    return (
        <Select label={label} value={value ? '1' : '0'} onChange={(next) => onChange(next === '1')}>
            <option value="1">{yes}</option>
            <option value="0">{no}</option>
        </Select>
    );
}

function Choices({
    label,
    value,
    choices,
    error,
    onChange,
}: {
    label: string;
    value: number | null;
    choices: Choice[];
    error?: string;
    onChange: (value: number | null) => void;
}) {
    return (
        <Select label={label} value={value} error={error} onChange={(next) => onChange(optionalNumber(next))}>
            <option value="">Not recorded</option>
            {choices.map((choice) => (
                <option key={choice.value} value={choice.value}>
                    {choice.label}
                </option>
            ))}
        </Select>
    );
}

/** The sectors a person can be ticked under, as buttons that switch on and off. */
export function SectorPicker({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: string[];
    options: { value: string; label: string }[];
    onChange: (value: string[]) => void;
}) {
    return (
        <div role="group" aria-label={label} className="flex flex-wrap gap-1">
            {options.map((option) => {
                const on = value.includes(option.value);

                return (
                    <label
                        key={option.value}
                        className={cn(
                            'inline-flex cursor-pointer items-center rounded border px-1.5 py-0.5 text-[12px] leading-4 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-offset-1',
                            on ? 'border-vms-slate bg-vms-slate text-white' : 'border-vms-line2 hover:bg-vms-soft bg-white',
                        )}
                    >
                        <input
                            type="checkbox"
                            className="sr-only"
                            checked={on}
                            onChange={() => onChange(on ? value.filter((chosen) => chosen !== option.value) : [...value, option.value])}
                        />
                        {option.label}
                    </label>
                );
            })}
        </div>
    );
}

/** The three detail columns of the record page, as inputs. */
export function editRows(
    form: VoterForm,
    errors: Errors,
    choices: EditChoices,
    change: Change,
): Record<'personal' | 'address' | 'other', [string, ReactNode][]> {
    const voter = wouldVote(form);
    const municipality = choices.municipalities.find((place) => place.id === form.municipality_id);
    const text = (label: string, key: 'first_name' | 'middle_name' | 'last_name' | 'contact_number', maxLength: number): [string, ReactNode] => [
        label,
        <Input label={label} value={form[key]} error={errors[key]} maxLength={maxLength} onChange={(value) => change({ [key]: value })} />,
    ];

    return {
        personal: [
            text('First name', 'first_name', 255),
            text('Middle name', 'middle_name', 255),
            text('Last name', 'last_name', 255),
            text('Contact', 'contact_number', 30),
            [
                'Birthdate',
                <Input
                    label="Birthdate"
                    type="date"
                    value={form.birthdate}
                    error={errors.birthdate}
                    onChange={(value) => change({ birthdate: value })}
                />,
            ],
            [
                'Age',
                <Input
                    label="Age"
                    type="number"
                    value={form.birthdate ? ageFrom(form.birthdate) : form.recorded_age}
                    error={errors.recorded_age}
                    disabled={Boolean(form.birthdate)}
                    onChange={(value) => change({ recorded_age: value })}
                />,
            ],
            [
                'Sex',
                <Select label="Sex" value={form.sex} error={errors.sex} onChange={(value) => change({ sex: value })}>
                    {!form.sex && <option value="">Choose</option>}
                    <option value="M">Male</option>
                    <option value="F">Female</option>
                </Select>,
            ],
            [
                'Voting status',
                voter ? (
                    <YesNo
                        label="Voting status"
                        yes="Active"
                        no="Inactive"
                        value={form.is_active_voter}
                        onChange={(value) => change({ is_active_voter: value })}
                    />
                ) : (
                    'Not a voter'
                ),
            ],
            [
                'Social media',
                <YesNo label="Social media" value={form.uses_social_media} onChange={(value) => change({ uses_social_media: value })} />,
            ],
        ],
        address: [
            [
                'Purok',
                <Input
                    label="Purok"
                    maxLength={30}
                    value={form.purok}
                    error={errors.purok}
                    disabled={choices.purok !== null}
                    onChange={(value) => change({ purok: value })}
                />,
            ],
            [
                'Barangay',
                <Select
                    label="Barangay"
                    value={form.barangay_id}
                    error={errors.barangay_id}
                    onChange={(value) => change({ barangay_id: optionalNumber(value) })}
                >
                    <option value="">Choose barangay</option>
                    {municipality?.barangays.map((barangay) => (
                        <option key={barangay.id} value={barangay.id}>
                            {barangay.name}
                        </option>
                    ))}
                </Select>,
            ],
            [
                'Municipality',
                <Select
                    label="Municipality"
                    value={form.municipality_id}
                    onChange={(value) => change({ municipality_id: Number(value), barangay_id: null })}
                >
                    {choices.municipalities.map((place) => (
                        <option key={place.id} value={place.id}>
                            {place.name}
                        </option>
                    ))}
                </Select>,
            ],
            ['District', municipality?.district ? `District ${municipality.district}` : 'Not recorded'],
            ['Province', 'Zamboanga del Sur'],
        ],
        other: [
            [
                'Income level',
                <Choices
                    label="Income level"
                    value={form.income_level}
                    choices={choices.incomeLevels}
                    onChange={(value) => change({ income_level: value })}
                />,
            ],
            [
                'Education',
                <Choices
                    label="Education"
                    value={form.education}
                    choices={choices.educationLevels}
                    onChange={(value) => change({ education: value })}
                />,
            ],
            [
                "Gov't program",
                <Choices
                    label="Gov't program"
                    value={form.government_program}
                    choices={choices.programs}
                    onChange={(value) => change({ government_program: value })}
                />,
            ],
            ['Sectors', <SectorPicker label="Sectors" value={form.sectors} options={choices.sectors} onChange={(sectors) => change({ sectors })} />],
            [
                'Community leader',
                voter ? <YesNo label="Community leader" value={form.is_leader} onChange={(value) => change({ is_leader: value })} /> : 'No',
            ],
            [
                'Data consent',
                <YesNo
                    label="Data consent"
                    yes="Recorded"
                    no="Pending"
                    value={form.has_consent}
                    onChange={(value) => change({ has_consent: value })}
                />,
            ],
        ],
    };
}

/** The reminder shown while editing, with the affiliation choice for voters. */
export function EditBar({ form, levels, change }: { form: VoterForm; levels: Level[]; change: Change }) {
    return (
        <div className="flex flex-wrap items-center gap-3 border-b border-[#f1deac] bg-[#fff8e6] px-4 py-2 text-[12.5px]">
            <span>
                You are editing. Change the fields, then press <b>Save changes</b>.
            </span>
            {wouldVote(form) && (
                <label className="flex items-center gap-2 font-semibold sm:ml-auto">
                    Affiliation
                    <select
                        value={form.affiliation ?? 2}
                        onChange={(event) => change({ affiliation: Number(event.target.value) })}
                        className="border-vms-line2 h-7 rounded border bg-white px-1.5 font-normal"
                    >
                        {levels.map((level) => (
                            <option key={level.value} value={level.value}>
                                {level.label}
                            </option>
                        ))}
                    </select>
                </label>
            )}
        </div>
    );
}
