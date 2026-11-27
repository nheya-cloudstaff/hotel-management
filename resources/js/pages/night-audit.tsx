import InputError from '@/components/input-error';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { businessDateStatusStyles } from '@/lib/business-date';
import { formatDay } from '@/lib/reservations';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface PendingStay {
    id: number;
    guest: string;
    room: string;
}

function PendingList({ title, stays, empty, action }: { title: string; stays: PendingStay[]; empty: string; action?: (stay: PendingStay) => void }) {
    return (
        <div className="bg-card rounded-xl border">
            <h2 className="border-b p-5 text-lg font-semibold">{title}</h2>
            <ul className="divide-y">
                {stays.map((stay) => (
                    <li key={stay.id} className="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                        <span>
                            <span className="font-semibold">{stay.guest}</span> <span className="text-muted-foreground">· Room {stay.room}</span>
                        </span>
                        <div className="flex gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('reservations.show', stay.id)}>Open</Link>
                            </Button>
                            {action && (
                                <Button variant="outline" size="sm" onClick={() => action(stay)}>
                                    Mark no-show
                                </Button>
                            )}
                        </div>
                    </li>
                ))}
                {stays.length === 0 && <li className="text-muted-foreground px-5 py-6 text-center text-sm">{empty}</li>}
            </ul>
        </div>
    );
}

export default function NightAudit({
    business_date: businessDate,
    departures,
    arrivals,
    blockers,
}: {
    business_date: string;
    departures: PendingStay[];
    arrivals: PendingStay[];
    blockers: string[];
}) {
    const { property, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [reviewing, setReviewing] = useState(false);
    const [processing, setProcessing] = useState(false);

    const markNoShow = (stay: PendingStay) => router.post(route('night-audit.no-show', stay.id), {}, { preserveScroll: true });

    const close = () =>
        router.post(
            route('night-audit.close'),
            { business_date: businessDate },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setReviewing(false),
            },
        );

    return (
        <AppLayout>
            <Head title="Night audit" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">Night audit</h1>
                        <p className="text-muted-foreground mt-1 flex items-center gap-2 text-sm">
                            {property.name} · Business date {formatDay(businessDate)}
                            <StatusPill {...businessDateStatusStyles.open} />
                        </p>
                    </div>

                    <Dialog open={reviewing} onOpenChange={setReviewing}>
                        <DialogTrigger asChild>
                            <Button>Review close</Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>Close {formatDay(businessDate)}</DialogTitle>
                                <DialogDescription>
                                    {blockers.length > 0
                                        ? 'Resolve these before closing the business date:'
                                        : 'No blockers. Closing saves the daily report and moves the business date forward one day.'}
                                </DialogDescription>
                            </DialogHeader>
                            {blockers.length > 0 && (
                                <ul className="list-disc space-y-1 pl-5 text-sm">
                                    {blockers.map((blocker) => (
                                        <li key={blocker}>{blocker}</li>
                                    ))}
                                </ul>
                            )}
                            <InputError message={errors.close} />
                            <DialogFooter>
                                <Button disabled={blockers.length > 0 || processing} onClick={close}>
                                    Close business date
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>
                </div>

                {errors.reservation && <p className="rounded-md bg-rose-50 px-4 py-3 text-sm text-rose-700">{errors.reservation}</p>}

                <div className="grid gap-6 lg:grid-cols-2">
                    <PendingList title="Departures awaiting checkout" stays={departures} empty="All departures are checked out." />
                    <PendingList title="Arrivals awaiting check-in" stays={arrivals} empty="All arrivals are checked in." action={markNoShow} />
                </div>
            </div>
        </AppLayout>
    );
}
