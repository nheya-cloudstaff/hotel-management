import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatDay, sourceLabels, type BookingSource } from '@/lib/reservations';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface GuestRow {
    id: number;
    name: string;
    last_stay: {
        id: number;
        room: string;
        check_in: string;
        check_out: string;
        source: BookingSource;
    } | null;
}

export default function Guests({ guests, search }: { guests: GuestRow[]; search: string }) {
    const { property } = usePage<SharedData>().props;
    const [term, setTerm] = useState(search);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        router.get(route('guests'), term.trim() ? { search: term.trim() } : {}, { preserveState: true, replace: true });
    };

    return (
        <AppLayout>
            <Head title="Guests" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">Guests</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {property.name} · {property.business_date}
                    </p>
                </div>

                <div className="bg-card rounded-xl border">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b p-5">
                        <h2 className="text-lg font-semibold">Guest directory</h2>
                        <form onSubmit={submit} className="flex gap-2" role="search">
                            <Input
                                type="search"
                                value={term}
                                onChange={(e) => setTerm(e.target.value)}
                                placeholder="Search by name"
                                aria-label="Search guests by name"
                                className="w-56"
                            />
                            <Button type="submit" variant="outline">
                                Search
                            </Button>
                        </form>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Guest</th>
                                    <th className="px-5 py-3 font-medium">Last listed stay</th>
                                    <th className="px-5 py-3 font-medium">Booking source</th>
                                    <th className="px-5 py-3 font-medium">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {guests.map((guest) => (
                                    <tr key={guest.id} className="border-b last:border-0">
                                        <td className="px-5 py-3">
                                            <Link href={route('guests.show', guest.id)} className="font-semibold hover:underline">
                                                {guest.name}
                                            </Link>
                                        </td>
                                        <td className="px-5 py-3">
                                            {guest.last_stay ? (
                                                <>
                                                    {formatDay(guest.last_stay.check_in)} – {formatDay(guest.last_stay.check_out)}
                                                    <span className="text-muted-foreground"> · Room {guest.last_stay.room}</span>
                                                </>
                                            ) : (
                                                <span className="text-muted-foreground">No stays</span>
                                            )}
                                        </td>
                                        <td className="px-5 py-3">{guest.last_stay ? sourceLabels[guest.last_stay.source] : '—'}</td>
                                        <td className="px-5 py-3 text-right">
                                            {guest.last_stay && (
                                                <Button variant="outline" size="sm" asChild>
                                                    <Link href={route('reservations.show', guest.last_stay.id)}>View stay</Link>
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {guests.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="text-muted-foreground px-5 py-8 text-center">
                                            {search ? `No guests match “${search}”.` : 'No guests yet.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
