import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { auth, property } = usePage<SharedData>().props;

    return (
        <header className="flex h-14 shrink-0 items-center justify-between gap-2 border-b px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                {breadcrumbs.length > 0 ? <Breadcrumbs breadcrumbs={breadcrumbs} /> : <span className="text-sm font-semibold">Hotel Operations</span>}
            </div>
            <div className="flex items-center gap-3 text-sm">
                <span className="bg-muted text-muted-foreground rounded-full px-3 py-1 text-xs font-medium">{property.name}</span>
                <span className="font-semibold">{auth.user.name}</span>
            </div>
        </header>
    );
}
