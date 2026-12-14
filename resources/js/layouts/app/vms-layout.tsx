import ConfirmDialog from '@/components/confirm-dialog';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { CopyCheck, House, Layers, LayoutDashboard, List, LogOut, Map as MapIcon, Megaphone, Settings, Users, type LucideIcon } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';

interface MenuItem {
    title: string;
    icon: LucideIcon;
    /** Left out while the page is not built yet. */
    url?: string;
    /** Marks the item as current on every page under this address, not only under its own. */
    section?: string;
}

const mainItems: MenuItem[] = [
    { title: 'Dashboard', icon: LayoutDashboard, url: '/dashboard' },
    { title: 'Master List', icon: List, url: '/voters' },
    { title: 'Household', icon: House, url: '/households' },
    { title: 'Map', icon: MapIcon, url: '/map' },
    { title: 'Programs', icon: Layers, url: '/programs' },
    { title: 'Campaign', icon: Megaphone, url: '/campaign' },
    { title: 'Duplicates', icon: CopyCheck, url: '/duplicates' },
    // Activities (/activities) and Reports (/reports) are hidden for now; their pages and routes still exist.
];

/** Accounts and settings affect everyone, so only an administrator can open them. */
const systemItems = (isAdministrator: boolean): MenuItem[] => [
    { title: 'Users', icon: Users, url: isAdministrator ? '/users' : undefined },
    { title: 'Settings', icon: Settings, url: isAdministrator ? '/settings/groups' : undefined, section: '/settings' },
];

function MenuLink({ item, currentUrl }: { item: MenuItem; currentUrl: string }) {
    const Icon = item.icon;
    const base = 'flex shrink-0 items-center gap-2.5 rounded-md px-2.5 py-2 text-[13px] whitespace-nowrap';

    if (!item.url) {
        return (
            <span
                className={cn(base, 'cursor-default text-[#5d6879]')}
                title={['Users', 'Settings'].includes(item.title) ? 'For administrators' : 'Not available yet'}
                aria-disabled="true"
            >
                <Icon className="size-4" />
                {item.title}
            </span>
        );
    }

    const root = item.section ?? item.url;
    const isCurrent = currentUrl === root || currentUrl.startsWith(`${root}?`) || currentUrl.startsWith(`${root}/`);

    return (
        <Link
            href={item.url}
            aria-current={isCurrent ? 'page' : undefined}
            className={cn(base, isCurrent ? 'bg-[#3a4658] font-semibold text-white' : 'text-[#aeb8c6] hover:bg-[#2a3444] hover:text-white')}
        >
            <Icon className="size-4" />
            {item.title}
        </Link>
    );
}

export default function VmsLayout({ children }: { children: ReactNode }) {
    const page = usePage<SharedData>();
    const [search, setSearch] = useState('');
    const [askingToSignOut, setAskingToSignOut] = useState(false);
    const [signingOut, setSigningOut] = useState(false);

    const signOut = () => router.post('/logout', {}, { onStart: () => setSigningOut(true), onFinish: () => setSigningOut(false) });

    const findVoter = (event: FormEvent) => {
        event.preventDefault();

        if (search.trim() !== '') {
            router.get('/voters', { q: search.trim() });
        }
    };

    return (
        <div className="text-vms-ink min-h-screen bg-[#f3f5f8] min-[901px]:grid min-[901px]:grid-cols-[200px_minmax(0,1fr)]">
            <aside className="bg-vms-nav min-[901px]:sticky min-[901px]:top-0 min-[901px]:h-screen min-[901px]:overflow-y-auto">
                <div className="px-4 pt-3.5 pb-1 text-lg font-extrabold tracking-wide text-white min-[901px]:pb-3">VMS</div>
                <nav className="flex gap-0.5 overflow-x-auto px-2 pb-2.5 min-[901px]:flex-col min-[901px]:overflow-visible">
                    {mainItems.map((item) => (
                        <MenuLink key={item.title} item={item} currentUrl={page.url} />
                    ))}
                    <div className="hidden px-2.5 pt-4 pb-1 text-[10.5px] font-semibold tracking-wider text-[#6b7789] uppercase min-[901px]:block">
                        System
                    </div>
                    {systemItems(page.props.auth.user.role === 'administrator').map((item) => (
                        <MenuLink key={item.title} item={item} currentUrl={page.url} />
                    ))}
                </nav>
            </aside>

            <div className="flex min-w-0 flex-col">
                <header className="border-vms-line flex min-h-[50px] flex-wrap items-center gap-x-3 gap-y-2 border-b bg-white px-4 py-2">
                    <span className="text-[13px] font-semibold">Zamboanga del Sur</span>
                    <form onSubmit={findVoter} className="order-last w-full sm:order-none sm:ml-2 sm:w-60">
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Find a voter, press Enter"
                            aria-label="Find a voter"
                            className="border-vms-line2 bg-vms-soft h-8 w-full rounded-md border px-2.5 text-[13px]"
                        />
                    </form>
                    <button
                        type="button"
                        onClick={() => setAskingToSignOut(true)}
                        className="text-vms-mute hover:text-vms-ink ml-auto flex cursor-pointer items-center gap-1 text-[13px]"
                    >
                        <LogOut className="size-3.5" />
                        Sign out
                    </button>
                </header>
                <main className="vms-page min-w-0 flex-1 p-4">{children}</main>
            </div>

            <ConfirmDialog
                open={askingToSignOut}
                onOpenChange={setAskingToSignOut}
                title="Sign out of the system?"
                description="You will need your username and password to sign in again."
                confirmLabel="Yes, sign out"
                onConfirm={signOut}
                processing={signingOut}
            />
        </div>
    );
}
