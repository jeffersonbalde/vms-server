import VmsLayout from '@/layouts/app/vms-layout';
import { type BreadcrumbItem } from '@/types';

interface AppLayoutProps {
    children: React.ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}

export default function AppLayout({ children }: AppLayoutProps) {
    return <VmsLayout>{children}</VmsLayout>;
}
