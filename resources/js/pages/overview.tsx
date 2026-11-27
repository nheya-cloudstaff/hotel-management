import { RoomCalendar, type CalendarData } from '@/components/room-calendar';
import { StatusPill, type StatusStyle } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

interface Kpis {
    in_house: number;
    sellable_rooms: number;
    arrivals_due: number;
    departures_due: number;
    turnover: number;
}

interface QueueItem {
    id: number;
    type: 'arrival' | 'departure';
    guest: string;
    room: string;
}

interface AttentionItem {
    label: string;
    href: string;
}

const queueStyles: Record<QueueItem['type'], StatusStyle> = {
    arrival: { label: 'Arrival', className: 'bg-blue-50 text-blue-700' },
    departure: { label: 'Departure', className: 'bg-amber-50 text-amber-700' },
};

function KpiCard({ label, value, detail }: { label: string; value: string; detail: string }) {
    return (
        <div className="bg-card rounded-xl border p-5">
            <div className="text-muted-foreground text-sm">{label}</div>
            <div className="mt-1 text-3xl font-bold">{value}</div>
            <div className="text-muted-foreground mt-1 text-xs">{detail}</div>
        </div>
    );
}

export default function Overview({
    kpis,
    queue,
    attention,
    calendar,
}: {
    kpis: Kpis;
    queue: QueueItem[];
    attention: AttentionItem[];
    calendar: CalendarData;
}) {
    const { property } = usePage<SharedData>().props;
    const occupancy = kpis.sellable_rooms > 0 ? Math.round((kpis.in_house / kpis.sellable_rooms) * 100) : 0;

    return (
        <AppLayout>
            <Head title="Front desk overview" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">Front desk overview</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {property.name} · {property.business_date}
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <KpiCard label="Occupancy" value={`${occupancy}%`} detail={`${kpis.in_house} of ${kpis.sellable_rooms} sellable rooms`} />
                    <KpiCard label="Arrivals due" value={String(kpis.arrivals_due)} detail="Awaiting check-in today" />
                    <KpiCard label="Departures due" value={String(kpis.departures_due)} detail="Awaiting checkout today" />
                    <KpiCard label="Room turnover" value={String(kpis.turnover)} detail="Rooms dirty or being cleaned" />
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <div className="bg-card rounded-xl border">
                        <h2 className="border-b p-5 text-lg font-semibold">Front desk queue</h2>
                        <ul className="divide-y">
                            {queue.map((item) => (
                                <li key={`${item.type}-${item.id}`} className="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                                    <div className="flex items-center gap-3">
                                        <StatusPill {...queueStyles[item.type]} />
                                        <span className="font-semibold">{item.guest}</span>
                                        <span className="text-muted-foreground">Room {item.room}</span>
                                    </div>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={route('reservations.show', item.id)}>Open</Link>
                                    </Button>
                                </li>
                            ))}
                            {queue.length === 0 && <li className="text-muted-foreground px-5 py-8 text-center text-sm">Nothing pending today.</li>}
                        </ul>
                    </div>

                    <div className="bg-card rounded-xl border">
                        <h2 className="border-b p-5 text-lg font-semibold">Needs attention</h2>
                        <ul className="divide-y">
                            {attention.map((item) => (
                                <li key={item.label} className="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                                    <span>{item.label}</span>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={item.href}>View</Link>
                                    </Button>
                                </li>
                            ))}
                            {attention.length === 0 && <li className="text-muted-foreground px-5 py-8 text-center text-sm">All clear.</li>}
                        </ul>
                    </div>
                </div>

                <RoomCalendar calendar={calendar} />
            </div>
        </AppLayout>
    );
}
