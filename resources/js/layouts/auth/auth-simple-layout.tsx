import AppLogoIcon from '@/components/app-logo-icon';
import { Link } from '@inertiajs/react';
import { CheckCheck, Megaphone, Users } from 'lucide-react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

const points = [
    { icon: Users, text: 'Every voter, household and purok in one list' },
    { icon: CheckCheck, text: 'Mark visits and track who is supporting' },
    { icon: Megaphone, text: 'Record campaign programs and who joined' },
];

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="bg-background grid min-h-svh lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            <aside className="bg-vms-nav relative hidden overflow-hidden text-white lg:flex lg:flex-col lg:justify-between lg:p-12">
                <div className="pointer-events-none absolute -top-24 -right-24 size-96 rounded-full bg-[#12805c]/25 blur-3xl" />
                <div className="pointer-events-none absolute -bottom-32 -left-20 size-96 rounded-full bg-[#2563eb]/20 blur-3xl" />

                <Link href={route('home')} className="relative flex items-center gap-3">
                    <AppLogoIcon className="size-11" />
                    <span className="text-2xl font-extrabold tracking-wide">VMS</span>
                </Link>

                <div className="relative max-w-md">
                    <h2 className="text-4xl leading-tight font-bold">Voters Management System</h2>
                    <p className="mt-3 text-lg text-[#b6c0cf]">Zamboanga del Sur</p>

                    <ul className="mt-10 space-y-5">
                        {points.map(({ icon: Icon, text }) => (
                            <li key={text} className="flex items-center gap-4 text-[15px] text-[#d6dde8]">
                                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-white/10">
                                    <Icon className="size-[18px]" />
                                </span>
                                {text}
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="relative text-xs text-[#7d8a9d]">For authorised campaign staff only. Everything you do here is recorded.</p>
            </aside>

            <main className="flex flex-col items-center justify-center p-6 md:p-10">
                <div className="w-full max-w-sm">
                    <div className="mb-8 flex flex-col items-center gap-3 lg:hidden">
                        <AppLogoIcon className="size-14" />
                        <div className="text-center">
                            <div className="text-xl font-extrabold tracking-wide">VMS</div>
                            <div className="text-muted-foreground text-sm">Voters Management System · Zamboanga del Sur</div>
                        </div>
                    </div>

                    <div className="flex flex-col gap-8">
                        <div className="space-y-1.5 lg:text-left text-center">
                            <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                            <p className="text-muted-foreground text-sm">{description}</p>
                        </div>
                        {children}
                    </div>
                </div>
            </main>
        </div>
    );
}
