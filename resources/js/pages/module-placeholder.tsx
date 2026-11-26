import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';

const today = new Intl.DateTimeFormat('en-US', {
    weekday: 'long',
    month: 'long',
    day: 'numeric',
    year: 'numeric',
    timeZone: 'Asia/Manila',
});

export default function ModulePlaceholder({ title }: { title: string }) {
    const { property } = usePage<SharedData>().props;

    return (
        <AppLayout>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{title}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {property.name} · {today.format(new Date())}
                    </p>
                </div>
                <div className="bg-card text-muted-foreground rounded-xl border p-8 text-sm">This module is coming in a later sprint.</div>
            </div>
        </AppLayout>
    );
}
