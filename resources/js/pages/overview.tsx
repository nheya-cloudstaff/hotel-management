import { RoomCalendar, type CalendarData } from '@/components/room-calendar';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';

export default function Overview({ calendar }: { calendar: CalendarData }) {
    const { property } = usePage<SharedData>().props;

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

                <RoomCalendar calendar={calendar} />
            </div>
        </AppLayout>
    );
}
