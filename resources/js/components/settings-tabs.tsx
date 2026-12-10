import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';

const tabs = [
    { title: 'Voter groups', href: '/settings/groups' },
    { title: 'Password', href: '/settings/password' },
];

/** The sections of the Settings page. */
export default function SettingsTabs({ current }: { current: string }) {
    return (
        <nav aria-label="Settings sections" className="border-vms-line mt-3 flex flex-wrap gap-x-5 border-b">
            {tabs.map((tab) => (
                <Link
                    key={tab.href}
                    href={tab.href}
                    aria-current={tab.href === current ? 'page' : undefined}
                    className={cn(
                        '-mb-px border-b-2 py-2 text-[13px]',
                        tab.href === current ? 'border-[#f26a0f] font-bold' : 'text-vms-mute hover:text-vms-ink border-transparent',
                    )}
                >
                    {tab.title}
                </Link>
            ))}
        </nav>
    );
}
