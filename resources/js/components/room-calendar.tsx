import { StatusPill, type StatusStyle } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { formatDay, formatWeekday, statusStyles, type ReservationStatus } from '@/lib/reservations';
import { cn } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

type BarTone = 'checked_in' | 'suitescape' | 'direct' | 'out_of_service';

interface ReservationBar {
    kind: 'reservation';
    id: number;
    label: string;
    start: number;
    span: number;
    tone: Exclude<BarTone, 'out_of_service'>;
    check_in: string;
    check_out: string;
    status: ReservationStatus;
}

interface OutOfServiceBar {
    kind: 'out_of_service';
    label: string;
    start: number;
    span: number;
    tone: 'out_of_service';
}

interface CalendarRoom {
    id: number;
    number: string;
    room_type: string;
    bars: (ReservationBar | OutOfServiceBar)[];
}

export interface CalendarData {
    days: string[];
    today: string;
    previous: string;
    next: string;
    rooms: CalendarRoom[];
}

const toneStyles: Record<BarTone, StatusStyle> = {
    checked_in: { label: 'Checked in', className: 'border-emerald-500 bg-emerald-50 text-emerald-800' },
    suitescape: { label: 'Suitescape PH', className: 'border-blue-500 bg-blue-50 text-blue-800' },
    direct: { label: 'Direct / walk-in', className: 'border-amber-500 bg-amber-50 text-amber-800' },
    out_of_service: { label: 'Out of service', className: 'border-slate-400 bg-slate-100 text-slate-600' },
};

const gridColumns = 'grid grid-cols-[7rem_repeat(7,minmax(5.5rem,1fr))]';

export function RoomCalendar({ calendar }: { calendar: CalendarData }) {
    const path = usePage().url.split('?')[0];
    const [selected, setSelected] = useState<{ bar: ReservationBar; room: string } | null>(null);
    const todayIndex = calendar.days.indexOf(calendar.today);

    return (
        <div className="bg-card rounded-xl border">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b p-5">
                <h2 className="text-lg font-semibold">Room calendar</h2>
                <div className="flex items-center gap-2">
                    <Button variant="outline" size="sm" asChild>
                        <Link href={`${path}?start=${calendar.previous}`} preserveScroll aria-label="Previous week">
                            ‹
                        </Link>
                    </Button>
                    <span className="min-w-32 text-center text-sm font-semibold">
                        {formatDay(calendar.days[0])} – {formatDay(calendar.days[calendar.days.length - 1])}
                    </span>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={`${path}?start=${calendar.next}`} preserveScroll aria-label="Next week">
                            ›
                        </Link>
                    </Button>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={path} preserveScroll>
                            Today
                        </Link>
                    </Button>
                </div>
            </div>

            <div className="overflow-x-auto">
                <div className="min-w-[46rem] text-sm">
                    <div className={cn(gridColumns, 'text-muted-foreground border-b')}>
                        <div className="px-3 py-2 font-medium">Room</div>
                        {calendar.days.map((day, index) => (
                            <div key={day} className={cn('border-l px-3 py-2', index === todayIndex && 'bg-blue-50 text-blue-700')}>
                                <div className="text-xs">{formatWeekday(day)}</div>
                                <div className="font-semibold">{formatDay(day)}</div>
                            </div>
                        ))}
                    </div>

                    {calendar.rooms.map((room) => (
                        <div key={room.id} className={cn(gridColumns, 'min-h-14 border-b last:border-0')}>
                            <div className="px-3 py-2" style={{ gridRow: 1, gridColumn: 1 }}>
                                <div className="font-semibold">{room.number}</div>
                                <div className="text-muted-foreground text-xs">{room.room_type}</div>
                            </div>
                            {calendar.days.map((day, index) => (
                                <div
                                    key={day}
                                    className={cn('border-l', index === todayIndex && 'bg-blue-50/60')}
                                    style={{ gridRow: 1, gridColumn: index + 2 }}
                                />
                            ))}
                            {room.bars.map((bar) => {
                                const style = { gridRow: 1, gridColumn: `${bar.start + 2} / span ${bar.span}` };
                                const className = cn(
                                    'z-10 mx-1 my-2 truncate rounded-md border-l-4 px-2 py-1.5 text-left text-sm font-medium',
                                    toneStyles[bar.tone].className,
                                );

                                return bar.kind === 'reservation' ? (
                                    <button
                                        key={`reservation-${bar.id}`}
                                        type="button"
                                        className={cn(className, 'cursor-pointer hover:brightness-95')}
                                        style={style}
                                        onClick={() => setSelected({ bar, room: room.number })}
                                    >
                                        {bar.label}
                                    </button>
                                ) : (
                                    <div key="out-of-service" className={className} style={style}>
                                        {bar.label}
                                    </div>
                                );
                            })}
                        </div>
                    ))}
                </div>
            </div>

            <div className="flex flex-wrap gap-2 border-t p-4">
                {(Object.keys(toneStyles) as BarTone[]).map((tone) => (
                    <StatusPill key={tone} label={toneStyles[tone].label} className={toneStyles[tone].className} />
                ))}
            </div>

            <Dialog open={selected !== null} onOpenChange={(open) => !open && setSelected(null)}>
                <DialogContent>
                    {selected && (
                        <>
                            <DialogHeader>
                                <DialogTitle>{selected.bar.label}</DialogTitle>
                            </DialogHeader>
                            <p className="text-muted-foreground text-sm">
                                Room {selected.room} · {formatDay(selected.bar.check_in)} – {formatDay(selected.bar.check_out)}
                            </p>
                            <div>
                                <StatusPill {...statusStyles[selected.bar.status]} />
                            </div>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}
