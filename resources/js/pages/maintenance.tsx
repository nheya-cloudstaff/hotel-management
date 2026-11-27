import InputError from '@/components/input-error';
import { StatusPill, type StatusStyle } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatDay, type RoomOption } from '@/lib/reservations';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

type WorkOrderStatus = 'open' | 'closed';

interface WorkOrderRow {
    id: number;
    room: string;
    description: string;
    out_of_service_through: string | null;
    status: WorkOrderStatus;
    created_on: string;
}

const statusStyles: Record<WorkOrderStatus, StatusStyle> = {
    open: { label: 'Open', className: 'bg-amber-50 text-amber-700' },
    closed: { label: 'Closed', className: 'bg-slate-100 text-slate-600' },
};

function NewWorkOrderDialog({ rooms }: { rooms: RoomOption[] }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, errors, processing, reset, clearErrors, transform } = useForm({
        room_id: '',
        description: '',
        out_of_service_through: '',
    });

    transform((values) => ({ ...values, out_of_service_through: values.out_of_service_through || null }));

    const changeOpen = (next: boolean) => {
        setOpen(next);
        if (!next) {
            reset();
            clearErrors();
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('work-orders.store'), { preserveScroll: true, onSuccess: () => changeOpen(false) });
    };

    return (
        <Dialog open={open} onOpenChange={changeOpen}>
            <DialogTrigger asChild>
                <Button>+ New work order</Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>New work order</DialogTitle>
                    </DialogHeader>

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

                    <div className="grid gap-2">
                        <Label htmlFor="description">Issue</Label>
                        <Input
                            id="description"
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                            maxLength={500}
                            required
                        />
                        <InputError message={errors.description} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="out_of_service_through">Out of service through (optional)</Label>
                        <Input
                            id="out_of_service_through"
                            type="date"
                            value={data.out_of_service_through}
                            onChange={(e) => setData('out_of_service_through', e.target.value)}
                        />
                        <InputError message={errors.out_of_service_through} />
                    </div>

                    <DialogFooter>
                        <Button disabled={processing}>Save work order</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Maintenance({ work_orders: workOrders, rooms }: { work_orders: WorkOrderRow[]; rooms: RoomOption[] }) {
    const { property, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    const clear = (order: WorkOrderRow) => router.post(route('work-orders.clear', order.id), {}, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title="Maintenance" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">Maintenance</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {property.name} · {property.business_date}
                        </p>
                    </div>
                    <NewWorkOrderDialog rooms={rooms} />
                </div>

                {errors.work_order && <p className="rounded-md bg-rose-50 px-4 py-3 text-sm text-rose-700">{errors.work_order}</p>}

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">Work orders</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Room</th>
                                    <th className="px-5 py-3 font-medium">Issue</th>
                                    <th className="px-5 py-3 font-medium">Out of service through</th>
                                    <th className="px-5 py-3 font-medium">Status</th>
                                    <th className="px-5 py-3 font-medium">Opened</th>
                                    <th className="px-5 py-3 font-medium">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {workOrders.map((order) => (
                                    <tr key={order.id} className="border-b last:border-0">
                                        <td className="px-5 py-3 font-semibold">{order.room}</td>
                                        <td className="px-5 py-3">{order.description}</td>
                                        <td className="px-5 py-3">{order.out_of_service_through ? formatDay(order.out_of_service_through) : '—'}</td>
                                        <td className="px-5 py-3">
                                            <StatusPill {...statusStyles[order.status]} />
                                        </td>
                                        <td className="px-5 py-3">{formatDay(order.created_on)}</td>
                                        <td className="px-5 py-3 text-right">
                                            {order.status === 'open' && (
                                                <Button variant="outline" size="sm" onClick={() => clear(order)}>
                                                    Clear repair
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {workOrders.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="text-muted-foreground px-5 py-8 text-center">
                                            No work orders yet.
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
