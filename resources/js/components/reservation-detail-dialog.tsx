import InputError from '@/components/input-error';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatPeso } from '@/lib/money';
import {
    formatDay,
    sourceLabels,
    statusStyles,
    type BookingSource,
    type ReservationAction,
    type ReservationStatus,
    type RoomOption,
} from '@/lib/reservations';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

export interface ReservationDetail {
    id: number;
    guest: string;
    room_id: number;
    room: string;
    room_type: string;
    check_in: string;
    check_out: string;
    nights: number;
    source: BookingSource;
    status: ReservationStatus;
    balance: number;
    actions: ReservationAction[];
    check_in_blocked: string | null;
    check_out_blocked: string | null;
}

function Detail({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

function EditStayForm({ reservation, rooms, onDone }: { reservation: ReservationDetail; rooms: RoomOption[]; onDone: () => void }) {
    const { data, setData, put, errors, processing } = useForm({
        room_id: String(reservation.room_id),
        check_in: reservation.check_in,
        check_out: reservation.check_out,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('reservations.update', reservation.id), { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <div className="grid gap-2">
                <Label htmlFor="edit_room_id">Room</Label>
                <Select value={data.room_id} onValueChange={(value) => setData('room_id', value)}>
                    <SelectTrigger id="edit_room_id">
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
                    <Label htmlFor="edit_check_in">Check-in</Label>
                    <Input id="edit_check_in" type="date" value={data.check_in} onChange={(e) => setData('check_in', e.target.value)} required />
                    <InputError message={errors.check_in} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="edit_check_out">Checkout</Label>
                    <Input id="edit_check_out" type="date" value={data.check_out} onChange={(e) => setData('check_out', e.target.value)} required />
                    <InputError message={errors.check_out} />
                </div>
            </div>

            <DialogFooter>
                <Button type="button" variant="outline" onClick={onDone}>
                    Back
                </Button>
                <Button disabled={processing}>Save changes</Button>
            </DialogFooter>
        </form>
    );
}

export function ReservationDetailDialog({
    reservation,
    rooms,
    onClose,
}: {
    reservation: ReservationDetail | null;
    rooms: RoomOption[];
    onClose: () => void;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState(false);
    const [processing, setProcessing] = useState(false);

    const close = () => {
        setEditing(false);
        onClose();
    };

    const transition = (name: 'check-in' | 'check-out' | 'cancel') => {
        if (!reservation) {
            return;
        }

        router.post(
            route(`reservations.${name}`, reservation.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const can = (action: ReservationAction) => reservation?.actions.includes(action) ?? false;

    return (
        <Dialog open={reservation !== null} onOpenChange={(open) => !open && close()}>
            <DialogContent>
                {reservation && (
                    <>
                        <DialogHeader>
                            <DialogTitle>{reservation.guest}</DialogTitle>
                            <DialogDescription>
                                Room {reservation.room} · {reservation.room_type}
                            </DialogDescription>
                        </DialogHeader>

                        <InputError message={errors.reservation} />

                        {editing ? (
                            <EditStayForm reservation={reservation} rooms={rooms} onDone={() => setEditing(false)} />
                        ) : (
                            <>
                                <dl className="grid grid-cols-2 gap-4 text-sm">
                                    <Detail label="Stay">
                                        {formatDay(reservation.check_in)} – {formatDay(reservation.check_out)} · {reservation.nights}{' '}
                                        {reservation.nights === 1 ? 'night' : 'nights'}
                                    </Detail>
                                    <Detail label="Source">{sourceLabels[reservation.source]}</Detail>
                                    <Detail label="Status">
                                        <StatusPill {...statusStyles[reservation.status]} />
                                    </Detail>
                                    <Detail label="Balance">
                                        {formatPeso(reservation.balance)}{' '}
                                        <Link
                                            href={route('cashiering.show', reservation.id)}
                                            className="text-primary ml-1 text-xs font-normal hover:underline"
                                        >
                                            Open folio
                                        </Link>
                                    </Detail>
                                </dl>

                                {reservation.check_out_blocked && (
                                    <p className="text-muted-foreground text-sm">Checkout unavailable: {reservation.check_out_blocked}</p>
                                )}
                                {reservation.check_in_blocked && (
                                    <p className="text-muted-foreground text-sm">Check-in unavailable: {reservation.check_in_blocked}</p>
                                )}
                                {reservation.actions.length > 0 && (
                                    <DialogFooter>
                                        {can('cancel') && (
                                            <Button variant="destructive" disabled={processing} onClick={() => transition('cancel')}>
                                                Cancel reservation
                                            </Button>
                                        )}
                                        {can('edit') && (
                                            <Button variant="outline" disabled={processing} onClick={() => setEditing(true)}>
                                                Edit stay
                                            </Button>
                                        )}
                                        {can('check_in') && (
                                            <Button disabled={processing} onClick={() => transition('check-in')}>
                                                Check in
                                            </Button>
                                        )}
                                        {can('check_out') && (
                                            <Button disabled={processing} onClick={() => transition('check-out')}>
                                                Check out
                                            </Button>
                                        )}
                                    </DialogFooter>
                                )}
                            </>
                        )}
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
