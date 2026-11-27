import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { readinessStyles, type Readiness } from '@/lib/rooms';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';

interface Housekeeper {
    id: number;
    name: string;
}

interface TurnoverRow {
    id: number;
    number: string;
    room_type: string;
    housekeeper: Housekeeper | null;
    readiness: Readiness;
    next: Readiness[];
}

const UNASSIGNED = 'unassigned';

export default function Housekeeping({
    rooms,
    housekeepers,
    can_assign: canAssign,
}: {
    rooms: TurnoverRow[];
    housekeepers: Housekeeper[];
    can_assign: boolean;
}) {
    const { property, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    const assign = (room: TurnoverRow, value: string) =>
        router.put(
            route('rooms.housekeeper.update', room.id),
            { housekeeper_id: value === UNASSIGNED ? null : Number(value) },
            { preserveScroll: true },
        );

    const mark = (room: TurnoverRow, readiness: Readiness) =>
        router.put(route('rooms.readiness.update', room.id), { readiness }, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title="Housekeeping" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">Housekeeping</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {property.name} · {property.business_date}
                    </p>
                </div>

                {(errors.readiness || errors.housekeeper_id) && (
                    <p className="rounded-md bg-rose-50 px-4 py-3 text-sm text-rose-700">{errors.readiness ?? errors.housekeeper_id}</p>
                )}

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">Room turnover</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Room</th>
                                    <th className="px-5 py-3 font-medium">Type</th>
                                    <th className="px-5 py-3 font-medium">Housekeeper</th>
                                    <th className="px-5 py-3 font-medium">Readiness</th>
                                    <th className="px-5 py-3 font-medium">Update</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rooms.map((room) => (
                                    <tr key={room.id} className="border-b last:border-0">
                                        <td className="px-5 py-3 font-semibold">{room.number}</td>
                                        <td className="px-5 py-3">{room.room_type}</td>
                                        <td className="px-5 py-3">
                                            {canAssign ? (
                                                <Select
                                                    value={room.housekeeper ? String(room.housekeeper.id) : UNASSIGNED}
                                                    onValueChange={(value) => assign(room, value)}
                                                >
                                                    <SelectTrigger className="w-44" aria-label={`Housekeeper for room ${room.number}`}>
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value={UNASSIGNED}>Unassigned</SelectItem>
                                                        {housekeepers.map((housekeeper) => (
                                                            <SelectItem key={housekeeper.id} value={String(housekeeper.id)}>
                                                                {housekeeper.name}
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            ) : (
                                                (room.housekeeper?.name ?? <span className="text-muted-foreground">Unassigned</span>)
                                            )}
                                        </td>
                                        <td className="px-5 py-3">
                                            <StatusPill {...readinessStyles[room.readiness]} />
                                        </td>
                                        <td className="px-5 py-3">
                                            {room.next.length > 0 ? (
                                                <div className="flex flex-wrap gap-2">
                                                    {room.next.map((readiness) => (
                                                        <Button key={readiness} variant="outline" size="sm" onClick={() => mark(room, readiness)}>
                                                            Mark {readinessStyles[readiness].label.toLowerCase()}
                                                        </Button>
                                                    ))}
                                                </div>
                                            ) : (
                                                <span className="text-muted-foreground">—</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {rooms.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="text-muted-foreground px-5 py-8 text-center">
                                            No rooms assigned to you.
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
