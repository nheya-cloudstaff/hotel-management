import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type ModuleNavGroup } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BedDouble,
    CalendarDays,
    ChartColumn,
    LayoutGrid,
    type LucideIcon,
    MoonStar,
    Settings,
    Sparkles,
    UserCog,
    Users,
    Wallet,
    Wrench,
} from 'lucide-react';

const moduleIcons: Record<string, LucideIcon> = {
    overview: LayoutGrid,
    reservations: CalendarDays,
    'rooms-rates': BedDouble,
    housekeeping: Sparkles,
    maintenance: Wrench,
    guests: Users,
    cashiering: Wallet,
    'night-audit': MoonStar,
    reports: ChartColumn,
    'channel-manager': ArrowLeftRight,
    staff: UserCog,
    'property-settings': Settings,
};

export function NavMain({ groups }: { groups: ModuleNavGroup[] }) {
    const page = usePage();

    return groups.map((group) => (
        <SidebarGroup key={group.title} className="px-2 py-0">
            <SidebarGroupLabel className="text-sidebar-foreground/60 tracking-wider uppercase">{group.title}</SidebarGroupLabel>
            <SidebarMenu>
                {group.items.map((item) => {
                    const Icon = moduleIcons[item.key];

                    return (
                        <SidebarMenuItem key={item.key}>
                            <SidebarMenuButton
                                asChild
                                isActive={page.url.startsWith(item.url)}
                                className="data-[active=true]:bg-sidebar-accent data-[active=true]:text-sidebar-accent-foreground"
                            >
                                <Link href={item.url} prefetch>
                                    {Icon && <Icon />}
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    ));
}
