import { Row } from '@/components/form-row';
import PasswordInput from '@/components/password-input';
import SettingsTabs from '@/components/settings-tabs';
import VmsLayout from '@/layouts/app/vms-layout';
import { Head, useForm } from '@inertiajs/react';
import { useRef, useState, type FormEvent } from 'react';

type Fields = { current_password: string; password: string; password_confirmation: string };

export default function Password() {
    const currentInput = useRef<HTMLInputElement>(null);
    const newInput = useRef<HTMLInputElement>(null);
    const [saved, setSaved] = useState(false);
    const form = useForm<Fields>({ current_password: '', password: '', password_confirmation: '' });
    const errors = form.errors as Partial<Record<keyof Fields, string>>;

    const change = (key: keyof Fields, value: string) => {
        form.setData(key, value);
        form.clearErrors(key);
        setSaved(false);
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put('/settings/password', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setSaved(true);
            },
            onError: (problems) => {
                if (problems.current_password) {
                    form.reset('current_password');
                    currentInput.current?.focus();
                } else if (problems.password) {
                    form.reset('password', 'password_confirmation');
                    newInput.current?.focus();
                }
            },
        });
    };

    return (
        <VmsLayout>
            <Head title="Change password" />

            <div className="max-w-3xl">
                <h1 className="text-lg font-bold">Settings</h1>
                <p className="text-vms-mute text-xs">Change the password of your account. Your username and email cannot be changed here.</p>

                <SettingsTabs current="/settings/password" />

                {saved && (
                    <div role="status" className="border-vms-ok text-vms-ok mt-3 border-l-4 bg-[#e7f5ef] px-3.5 py-2 text-[12.5px] font-semibold">
                        ✓ Your password was changed. Phones signed in with the old password were signed out.
                    </div>
                )}

                <form onSubmit={save} className="border-vms-line2 mt-3 border bg-white px-2 py-2">
                    <Row label="Current password" htmlFor="current_password" required error={errors.current_password}>
                        <PasswordInput
                            id="current_password"
                            ref={currentInput}
                            value={form.data.current_password}
                            onChange={(event) => change('current_password', event.target.value)}
                            autoComplete="current-password"
                            className="h-8 rounded text-[13px]"
                        />
                    </Row>
                    <Row label="New password" htmlFor="password" required error={errors.password}>
                        <PasswordInput
                            id="password"
                            ref={newInput}
                            value={form.data.password}
                            onChange={(event) => change('password', event.target.value)}
                            autoComplete="new-password"
                            className="h-8 rounded text-[13px]"
                        />
                        <p className="text-vms-mute mt-1 text-xs">At least 8 characters.</p>
                    </Row>
                    <Row label="Confirm new password" htmlFor="password_confirmation" required error={errors.password_confirmation}>
                        <PasswordInput
                            id="password_confirmation"
                            value={form.data.password_confirmation}
                            onChange={(event) => change('password_confirmation', event.target.value)}
                            autoComplete="new-password"
                            className="h-8 rounded text-[13px]"
                        />
                    </Row>

                    <div className="px-2 py-3">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="h-9 cursor-pointer rounded-[3px] bg-[#f26a0f] px-5 text-[13px] font-bold text-white hover:bg-[#d4570a] disabled:cursor-default disabled:opacity-60"
                        >
                            {form.processing ? 'Saving…' : 'Change password'}
                        </button>
                    </div>
                </form>
            </div>
        </VmsLayout>
    );
}
