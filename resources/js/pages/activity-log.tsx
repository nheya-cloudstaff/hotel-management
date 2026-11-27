import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatTimestamp } from '@/lib/datetime';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

interface Entry {
    id: number;
    time: string;
    actor: string | null;
    description: string;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
}

interface Filters {
    date: string | null;
    user: number | null;
}

const ALL = 'all';

export default function ActivityLog({
    entries,
    filters,
    staff,
}: {
    entries: Paginated<Entry>;
    filters: Filters;
    staff: { id: number; name: string }[];
}) {
    const { property } = usePage<SharedData>().props;
    const apply = (next: Partial<{ date: string | null; user: string | null }>) => {
        const merged = { date: filters.date, user: filters.user ? String(filters.user) : null, ...next };
        const query = Object.fromEntries(Object.entries(merged).filter(([, value]) => value));
        router.get(route('staff.activity'), query, { preserveState: true, replace: true });
    };

    return (
        <AppLayout>
            <Head title="Activity log" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <Link href={route('staff')} className="text-muted-foreground text-sm hover:underline">
                        ‹ Staff &amp; activity
                    </Link>
                    <h1 className="mt-1 text-3xl font-bold tracking-tight">Activity log</h1>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Input
                        type="date"
                        value={filters.date ?? ''}
                        onChange={(e) => apply({ date: e.target.value || null })}
                        aria-label="Filter by date"
                        className="w-44"
                    />
                    <Select
                        value={filters.user ? String(filters.user) : ALL}
                        onValueChange={(value) => apply({ user: value === ALL ? null : value })}
                    >
                        <SelectTrigger className="w-52" aria-label="Filter by staff member">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>All staff</SelectItem>
                            {staff.map((member) => (
                                <SelectItem key={member.id} value={String(member.id)}>
                                    {member.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {(filters.date || filters.user) && (
                        <Button variant="ghost" size="sm" onClick={() => router.get(route('staff.activity'))}>
                            Clear filters
                        </Button>
                    )}
                </div>

                <div className="bg-card rounded-xl border">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Time</th>
                                    <th className="px-5 py-3 font-medium">Staff</th>
                                    <th className="px-5 py-3 font-medium">Activity</th>
                                </tr>
                            </thead>
                            <tbody>
                                {entries.data.map((entry) => (
                                    <tr key={entry.id} className="border-b last:border-0">
                                        <td className="text-muted-foreground px-5 py-3 whitespace-nowrap">
                                            {formatTimestamp(entry.time, property.timezone)}
                                        </td>
                                        <td className="px-5 py-3">{entry.actor ?? <span className="text-muted-foreground">System</span>}</td>
                                        <td className="px-5 py-3">{entry.description}</td>
                                    </tr>
                                ))}
                                {entries.data.length === 0 && (
                                    <tr>
                                        <td colSpan={3} className="text-muted-foreground px-5 py-8 text-center">
                                            No activity matches these filters.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    {entries.links.length > 3 && (
                        <nav className="flex flex-wrap gap-1 border-t p-4" aria-label="Pages">
                            {entries.links.map((link, index) =>
                                link.url ? (
                                    <Button key={index} variant={link.active ? 'default' : 'outline'} size="sm" asChild>
                                        <Link href={link.url} preserveState dangerouslySetInnerHTML={{ __html: link.label }} />
                                    </Button>
                                ) : (
                                    <span
                                        key={index}
                                        className="text-muted-foreground px-2 py-1 text-sm"
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ),
                            )}
                        </nav>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
