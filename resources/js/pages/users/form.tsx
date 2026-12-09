import { ChoiceButtons, control, Row } from '@/components/form-row';
import Section, { buttonClass } from '@/components/page-section';
import VmsLayout from '@/layouts/app/vms-layout';
import { cn } from '@/lib/utils';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

interface Account {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    role: string | null;
    district: number | null;
    municipality_id: number | null;
    barangay_id: number | null;
    purok: string | null;
    is_active: boolean;
    isSelf: boolean;
}

/** What a new account starts with when it is added from a place that has none. */
interface Preset {
    role: string;
    district: number | null;
    municipality_id: number | null;
    barangay_id: number | null;
    purok: string | null;
}

interface UserFormProps {
    account: Account | null;
    preset: Preset | null;
    roles: { value: string; label: string }[];
    municipalities: { id: number; name: string; barangays: { id: number; name: string }[] }[];
}

type Fields = {
    name: string;
    username: string;
    email: string;
    password: string;
    role: string;
    district: number | null;
    municipality_id: string;
    barangay_id: string;
    purok: string;
    is_active: boolean;
};

/** What each role can see, and which parts of an area it needs. */
const ROLES: Record<string, { sees: string; needs: ('district' | 'municipality' | 'barangay' | 'purok')[] }> = {
    administrator: { sees: 'Sees every area, and manages users and settings.', needs: [] },
    provincial_coordinator: { sees: 'Sees and updates the records of the whole province, both districts.', needs: [] },
    district_coordinator: { sees: 'Sees and updates the records of one district.', needs: ['district'] },
    municipal_coordinator: { sees: 'Sees and updates the records of one city or municipality.', needs: ['municipality'] },
    barangay_coordinator: { sees: 'Sees and updates the records of one barangay.', needs: ['municipality', 'barangay'] },
    purok_president: { sees: 'Sees and updates the records of one purok.', needs: ['municipality', 'barangay', 'purok'] },
};

const text = (value: number | string | null | undefined) => (value === null || value === undefined ? '' : String(value));

export default function UserForm({ account, preset, roles, municipalities }: UserFormProps) {
    const start = account ?? preset;
    const form = useForm<Fields>({
        name: account?.name ?? '',
        username: account?.username ?? '',
        email: account?.email ?? '',
        password: '',
        role: start?.role ?? 'purok_president',
        district: start?.district ?? null,
        municipality_id: text(start?.municipality_id),
        barangay_id: text(start?.barangay_id),
        purok: text(start?.purok),
        is_active: account?.is_active ?? true,
    });
    const { data } = form;
    const errors = form.errors as Partial<Record<keyof Fields, string>>;
    const [showPassword, setShowPassword] = useState(false);
    const role = ROLES[data.role] ?? { sees: '', needs: [] };
    const municipality = municipalities.find((place) => String(place.id) === data.municipality_id);
    const title = account === null ? 'Add user' : 'Edit user';

    // A field stops being marked in red as soon as it is changed.
    const change = (changes: Partial<Fields>) => {
        form.setData((current) => ({ ...current, ...changes }));
        form.clearErrors(...(Object.keys(changes) as (keyof Fields)[]));
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        const options = { onError: () => window.scrollTo(0, 0) };

        if (account === null) {
            form.post('/users', options);
        } else {
            form.put(`/users/${account.id}`, options);
        }
    };

    const input = (key: 'name' | 'username' | 'email', label: string, placeholder: string, required = false) => (
        <Row label={label} htmlFor={key} required={required} error={errors[key]}>
            <input
                id={key}
                value={data[key]}
                onChange={(event) => change({ [key]: event.target.value })}
                placeholder={placeholder}
                maxLength={key === 'username' ? 50 : key === 'name' ? 100 : 255}
                autoComplete="off"
                autoCapitalize={key === 'name' ? 'words' : 'none'}
                className={control}
            />
        </Row>
    );

    return (
        <VmsLayout>
            <Head title={title} />

            <div className="text-vms-mute mb-2.5 flex flex-wrap items-center gap-2.5 text-[12.5px]">
                <Link href="/users" className={buttonClass}>
                    ← Back to Users
                </Link>
                {account !== null && (
                    <Link href={`/users?level=log&user=${account.id}`} className={buttonClass}>
                        View activity
                    </Link>
                )}
                <span>
                    Users <b className="text-vms-ink font-semibold">/ {account?.name ?? 'Add user'}</b>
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

                <Section title="Sign in">
                    {input('name', 'Full name', 'Juan Dela Cruz', true)}
                    {input('username', 'Username', 'juan.delacruz', true)}
                    {input('email', 'Email', 'Optional')}
                    <Row
                        label={account === null ? 'Password' : 'New password'}
                        htmlFor="password"
                        required={account === null}
                        error={errors.password}
                    >
                        <div className="flex gap-2">
                            <input
                                id="password"
                                type={showPassword ? 'text' : 'password'}
                                value={data.password}
                                onChange={(event) => change({ password: event.target.value })}
                                placeholder={account === null ? 'At least 8 characters' : 'Leave empty to keep the current one'}
                                autoComplete="new-password"
                                className={control}
                            />
                            <button type="button" onClick={() => setShowPassword(!showPassword)} className={buttonClass}>
                                {showPassword ? 'Hide' : 'Show'}
                            </button>
                        </div>
                    </Row>
                </Section>

                <Section title="Access">
                    <Row label="Role" htmlFor="role" required error={errors.role}>
                        <select
                            id="role"
                            value={data.role}
                            onChange={(event) => change({ role: event.target.value })}
                            disabled={account?.isSelf}
                            className={control}
                        >
                            {roles.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        <p className="text-vms-mute mt-1 text-xs">{account?.isSelf ? 'You cannot change your own role.' : role.sees}</p>
                    </Row>
                    {role.needs.includes('district') && (
                        <Row label="District" required error={errors.district}>
                            <ChoiceButtons
                                label="District"
                                value={data.district}
                                options={[
                                    { value: 1, label: 'District 1' },
                                    { value: 2, label: 'District 2' },
                                ]}
                                onChange={(district) => change({ district })}
                            />
                        </Row>
                    )}
                    {role.needs.includes('municipality') && (
                        <Row label="Municipality" htmlFor="municipality_id" required error={errors.municipality_id}>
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
                    )}
                    {role.needs.includes('barangay') && (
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
                    )}
                    {role.needs.includes('purok') && (
                        <Row label="Purok" htmlFor="purok" required error={errors.purok}>
                            <input
                                id="purok"
                                value={data.purok}
                                onChange={(event) => change({ purok: event.target.value })}
                                placeholder="1 or 1-A"
                                maxLength={30}
                                autoComplete="off"
                                className={control}
                            />
                        </Row>
                    )}
                    {account !== null && !account.isSelf && (
                        <Row label="Status" error={errors.is_active}>
                            <ChoiceButtons
                                label="Status"
                                value={data.is_active ? 'active' : 'inactive'}
                                options={[
                                    { value: 'active', label: 'Active' },
                                    { value: 'inactive', label: 'Inactive' },
                                ]}
                                onChange={(status) => change({ is_active: status === 'active' })}
                            />
                            {!data.is_active && <p className="text-vms-mute mt-1 text-xs">This account can no longer sign in.</p>}
                        </Row>
                    )}
                </Section>

                <div className="flex flex-wrap gap-2 px-4 pt-4">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className={cn(buttonClass, 'border-vms-slate bg-vms-slate hover:bg-vms-slate text-white')}
                    >
                        {form.processing ? 'Saving…' : account === null ? 'Add user' : 'Save changes'}
                    </button>
                    <Link href="/users" className={buttonClass}>
                        Cancel
                    </Link>
                </div>
            </form>
        </VmsLayout>
    );
}
