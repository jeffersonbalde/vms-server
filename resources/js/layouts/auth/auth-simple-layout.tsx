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
            <div className="w-full max-w-[340px] border border-[#d5dbe3] border-t-8 border-t-[#f26a0f] bg-white px-6 py-6 shadow-sm">
                <Link href={route('home')} className="flex flex-col items-center gap-1 text-center">
                    <AppLogoIcon className="size-12" />
                    <span className="mt-2 text-xl leading-none font-extrabold tracking-wide text-[#1f2733]">VMS</span>
                    <span className="text-muted-foreground text-sm">Voters Management System</span>
                </Link>

                <div className="mt-5 flex flex-col gap-4">
                    {(title || description) && (
                        <div className="space-y-1">
                            {title && <h1 className="text-base font-semibold tracking-tight">{title}</h1>}
                            {description && <p className="text-muted-foreground text-sm">{description}</p>}
                        </div>
                    )}
                    {children}
                </div>
            </div>
        </div>
    );
}
