import InputError from '@/components/input-error';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDay, sourceLabels, statusStyles, type BookingSource, type ReservationStatus } from '@/lib/reservations';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface GuestDetail {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    reservations: {
        id: number;
        room: string;
        check_in: string;
        check_out: string;
        source: BookingSource;
        status: ReservationStatus;
    }[];
}

export default function GuestPage({ guest }: { guest: GuestDetail }) {
    const { data, setData, put, errors, processing, recentlySuccessful } = useForm({
        name: guest.name,
        email: guest.email ?? '',
        phone: guest.phone ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('guests.update', guest.id), { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title={guest.name} />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <Link href={route('guests')} className="text-muted-foreground text-sm hover:underline">
                        ‹ Guests
                    </Link>
                    <h1 className="mt-1 text-3xl font-bold tracking-tight">{guest.name}</h1>
                </div>

                <form onSubmit={submit} className="bg-card space-y-4 rounded-xl border p-5">
                    <h2 className="text-lg font-semibold">Contact details</h2>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="name">Name</Label>
                            <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required maxLength={255} />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email</Label>
                            <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} maxLength={255} />
                            <InputError message={errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="phone">Phone</Label>
                            <Input id="phone" type="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} maxLength={30} />
                            <InputError message={errors.phone} />
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <Button disabled={processing}>Save contact details</Button>
                        {recentlySuccessful && <p className="text-muted-foreground text-sm">Saved.</p>}
                    </div>
                </form>

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">Reservations</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Stay</th>
                                    <th className="px-5 py-3 font-medium">Room</th>
                                    <th className="px-5 py-3 font-medium">Source</th>
                                    <th className="px-5 py-3 font-medium">Status</th>
                                    <th className="px-5 py-3 font-medium">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {guest.reservations.map((reservation) => (
                                    <tr key={reservation.id} className="border-b last:border-0">
                                        <td className="px-5 py-3">
                                            {formatDay(reservation.check_in)} – {formatDay(reservation.check_out)}
                                        </td>
                                        <td className="px-5 py-3">{reservation.room}</td>
                                        <td className="px-5 py-3">{sourceLabels[reservation.source]}</td>
                                        <td className="px-5 py-3">
                                            <StatusPill {...statusStyles[reservation.status]} />
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            <Button variant="outline" size="sm" asChild>
                                                <Link href={route('reservations.show', reservation.id)}>View stay</Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                                {guest.reservations.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="text-muted-foreground px-5 py-8 text-center">
                                            No reservations yet.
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
