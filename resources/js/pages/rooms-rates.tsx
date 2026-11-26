import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

const peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 0, maximumFractionDigits: 2 });

type Readiness = 'clean' | 'dirty' | 'cleaning' | 'inspected';
type InventoryStatus = 'sellable' | 'out_of_service';

interface RoomRow {
    id: number;
    number: string;
    room_type: string;
    base_rate: number;
    readiness: Readiness;
    inventory_status: InventoryStatus;
}

interface RoomTypeOption {
    id: number;
    name: string;
    base_rate: number;
}

const readinessStyles: Record<Readiness, { label: string; className: string }> = {
    clean: { label: 'Clean', className: 'bg-emerald-50 text-emerald-700' },
    dirty: { label: 'Dirty', className: 'bg-rose-50 text-rose-700' },
    cleaning: { label: 'Cleaning', className: 'bg-amber-50 text-amber-700' },
    inspected: { label: 'Inspected', className: 'bg-blue-50 text-blue-700' },
};

const inventoryStyles: Record<InventoryStatus, { label: string; className: string }> = {
    sellable: { label: 'Sellable', className: 'bg-emerald-50 text-emerald-700' },
    out_of_service: { label: 'Out of service', className: 'bg-slate-100 text-slate-600' },
};

function StatusPill({ label, className }: { label: string; className: string }) {
    return <span className={cn('rounded-full px-2.5 py-1 text-xs font-medium', className)}>{label}</span>;
}

function EditRateDialog({ roomTypes }: { roomTypes: RoomTypeOption[] }) {
    const [open, setOpen] = useState(false);
    const [roomTypeId, setRoomTypeId] = useState(String(roomTypes[0]?.id ?? ''));
    const { data, setData, put, errors, processing, reset, clearErrors } = useForm({
        base_rate: roomTypes[0] ? String(roomTypes[0].base_rate / 100) : '',
    });

    const selectRoomType = (id: string) => {
        setRoomTypeId(id);
        const type = roomTypes.find((option) => String(option.id) === id);
        setData('base_rate', type ? String(type.base_rate / 100) : '');
        clearErrors();
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        put(route('room-types.rate.update', roomTypeId), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                reset();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">Edit rate</Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Edit nightly rate</DialogTitle>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="room_type">Room type</Label>
                        <Select value={roomTypeId} onValueChange={selectRoomType}>
                            <SelectTrigger id="room_type">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {roomTypes.map((type) => (
                                    <SelectItem key={type.id} value={String(type.id)}>
                                        {type.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="base_rate">Base rate (₱)</Label>
                        <Input
                            id="base_rate"
                            type="number"
                            min="0.01"
                            step="0.01"
                            value={data.base_rate}
                            onChange={(e) => setData('base_rate', e.target.value)}
                            required
                        />
                        <InputError message={errors.base_rate} />
                    </div>

                    <DialogFooter>
                        <Button disabled={processing}>Save rate</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function RoomsRates({ rooms, roomTypes }: { rooms: RoomRow[]; roomTypes: RoomTypeOption[] }) {
    const { property } = usePage<SharedData>().props;

    return (
        <AppLayout>
            <Head title="Rooms & rates" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">Rooms & rates</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {property.name} · {property.business_date}
                    </p>
                </div>

                <div className="bg-card rounded-xl border">
                    <div className="flex items-center justify-between border-b p-5">
                        <h2 className="text-lg font-semibold">Room inventory & nightly rates</h2>
                        <EditRateDialog roomTypes={roomTypes} />
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Room</th>
                                    <th className="px-5 py-3 font-medium">Room type</th>
                                    <th className="px-5 py-3 font-medium">Base rate</th>
                                    <th className="px-5 py-3 font-medium">Readiness</th>
                                    <th className="px-5 py-3 font-medium">Inventory</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rooms.map((room) => (
                                    <tr key={room.id} className="border-b last:border-0">
                                        <td className="px-5 py-3 font-semibold">{room.number}</td>
                                        <td className="px-5 py-3">{room.room_type}</td>
                                        <td className="px-5 py-3">{peso.format(room.base_rate / 100)}</td>
                                        <td className="px-5 py-3">
                                            <StatusPill {...readinessStyles[room.readiness]} />
                                        </td>
                                        <td className="px-5 py-3">
                                            <StatusPill {...inventoryStyles[room.inventory_status]} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
