import AppLogoIcon from '@/components/app-logo-icon';
import { Link } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh items-center justify-center bg-[#eceff3] p-4 md:p-8">
            <div className="w-full max-w-[380px] border border-[#d5dbe3] border-t-8 border-t-[#f26a0f] bg-white px-7 py-8 shadow-sm">
                <Link href={route('home')} className="flex flex-col items-center gap-1 text-center">
                    <AppLogoIcon className="size-14" />
                    <span className="mt-3 text-[22px] leading-none font-extrabold tracking-wide text-[#1f2733]">VMS</span>
                    <span className="text-muted-foreground text-sm">Voters Management System</span>
                </Link>

                <div className="mt-6 flex flex-col gap-6">
                    <div className="space-y-1">
                        <h1 className="text-lg font-semibold tracking-tight">{title}</h1>
                        <p className="text-muted-foreground text-sm">{description}</p>
                    </div>
                    {children}
                </div>

                <p className="text-muted-foreground mt-6 text-center text-xs">Everything you do here is recorded. For authorised campaign staff only.</p>
            </div>
        </div>
    );
}
