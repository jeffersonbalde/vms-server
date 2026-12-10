import VmsSeal from '@/components/vms-seal';
import { Link } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col bg-[#f2f4f7] text-[#1d2433]">
            <header className="border-b-4 border-[#f26a0f] bg-white px-5 py-3 md:px-8">
                <Link href={route('home')} className="flex items-center gap-3.5">
                    <VmsSeal className="size-11 shrink-0" />
                    <span>
                        <span className="block text-base leading-tight font-bold">Voters Management System</span>
                        <span className="text-muted-foreground block text-[13px]">Province of Zamboanga del Sur</span>
                    </span>
                </Link>
            </header>

            <main className="flex flex-1 items-center justify-center px-4 py-8">
                <div className="vms-page w-full max-w-[380px] border border-[#cfd6df] border-t-[3px] border-t-[#1f2733] bg-white px-6 py-6">
                    {(title || description) && (
                        <div className="mb-4">
                            {title && <h1 className="text-[17px] font-semibold">{title}</h1>}
                            {description && <p className="text-muted-foreground mt-0.5 text-[13px]">{description}</p>}
                        </div>
                    )}
                    {children}
                </div>
            </main>

            <footer className="bg-[#1f2733] px-6 py-3 text-center text-[11.5px] text-[#aeb8c6]">Authorized personnel only. Activity on this system is recorded.</footer>
        </div>
    );
}
