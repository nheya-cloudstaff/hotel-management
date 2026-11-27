import InputError from '@/components/input-error';
import { ReservationDetailDialog, type ReservationDetail } from '@/components/reservation-detail-dialog';
import { RoomCalendar, type CalendarData } from '@/components/room-calendar';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatDay, sourceLabels, statusStyles, type BookingSource, type ReservationStatus, type RoomOption } from '@/lib/reservations';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface ReservationRow {
    id: number;
    guest: string;
    source: BookingSource;
    room: string;
    check_in: string;
    check_out: string;
    status: ReservationStatus;
}

function NewReservationDialog({ rooms }: { rooms: RoomOption[] }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, errors, processing, reset, clearErrors } = useForm({
        guest_name: '',
        room_id: '',
        check_in: '',
        check_out: '',
        source: 'direct',
    });

    const changeOpen = (next: boolean) => {
        setOpen(next);
        if (!next) {
            reset();
            clearErrors();
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('reservations.store'), {
            preserveScroll: true,
            onSuccess: () => changeOpen(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={changeOpen}>
            <DialogTrigger asChild>
                <Button>+ New reservation</Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>New reservation</DialogTitle>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="guest_name">Guest name</Label>
                        <Input id="guest_name" value={data.guest_name} onChange={(e) => setData('guest_name', e.target.value)} required />
                        <InputError message={errors.guest_name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="room_id">Room</Label>
                        <Select value={data.room_id} onValueChange={(value) => setData('room_id', value)}>
                            <SelectTrigger id="room_id">
                                <SelectValue placeholder="Select a room" />
                            </SelectTrigger>
                            <SelectContent>
                                {rooms.map((room) => (
                                    <SelectItem key={room.id} value={String(room.id)}>
                                        {room.number} · {room.room_type}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.room_id} />
                    </div>

                    <div className="grid grid-cols-2 gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="check_in">Check-in</Label>
                            <Input id="check_in" type="date" value={data.check_in} onChange={(e) => setData('check_in', e.target.value)} required />
                            <InputError message={errors.check_in} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="check_out">Checkout</Label>
                            <Input
                                id="check_out"
                                type="date"
                                value={data.check_out}
                                onChange={(e) => setData('check_out', e.target.value)}
                                required
                            />
                            <InputError message={errors.check_out} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="source">Booking source</Label>
                        <Select value={data.source} onValueChange={(value) => setData('source', value)}>
                            <SelectTrigger id="source">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {(Object.keys(sourceLabels) as BookingSource[]).map((source) => (
                                    <SelectItem key={source} value={source}>
                                        {sourceLabels[source]}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.source} />
                    </div>

                    <DialogFooter>
                        <Button disabled={processing}>Save reservation</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Reservations({
    selected,
    calendar,
    reservations,
    rooms,
}: {
    selected: ReservationDetail | null;
    calendar: CalendarData;
    reservations: ReservationRow[];
    rooms: RoomOption[];
}) {
    const { property } = usePage<SharedData>().props;
    const week = { start: calendar.days[0] };

    const closeDetail = () => router.get(route('reservations'), week, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title="Reservations" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">Reservations</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {property.name} · {property.business_date}
                        </p>
                    </div>
                    <NewReservationDialog rooms={rooms} />
                </div>

                <RoomCalendar calendar={calendar} />

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">All reservations</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Guest</th>
                                    <th className="px-5 py-3 font-medium">Room</th>
                                    <th className="px-5 py-3 font-medium">Stay</th>
                                    <th className="px-5 py-3 font-medium">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {reservations.map((reservation) => (
                                    <tr key={reservation.id} className="border-b last:border-0">
                                        <td className="px-5 py-3">
                                            <Link
                                                href={route('reservations.show', reservation.id)}
                                                data={week}
                                                preserveScroll
                                                className="font-semibold hover:underline"
                                            >
                                                {reservation.guest}
                                            </Link>
                                            <div className="text-muted-foreground text-xs">{sourceLabels[reservation.source]}</div>
                                        </td>
                                        <td className="px-5 py-3">{reservation.room}</td>
                                        <td className="px-5 py-3">
                                            {formatDay(reservation.check_in)} – {formatDay(reservation.check_out)}
                                        </td>
                                        <td className="px-5 py-3">
                                            <StatusPill {...statusStyles[reservation.status]} />
                                        </td>
                                    </tr>
                                ))}
                                {reservations.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="text-muted-foreground px-5 py-8 text-center">
                                            No reservations yet.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <ReservationDetailDialog reservation={selected} rooms={rooms} onClose={closeDetail} />
        </AppLayout>
    );
}
