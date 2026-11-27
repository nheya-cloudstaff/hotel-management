import { type StatusStyle } from '@/components/status-pill';

export type BookingSource = 'direct' | 'walk_in' | 'suitescape';
export type ReservationAction = 'check_in' | 'edit' | 'cancel' | 'check_out';
export type ReservationStatus = 'confirmed' | 'checked_in' | 'checked_out' | 'cancelled' | 'no_show';

export interface RoomOption {
    id: number;
    number: string;
    room_type: string;
}

export const sourceLabels: Record<BookingSource, string> = {
    direct: 'Direct',
    walk_in: 'Walk-in',
    suitescape: 'Suitescape PH',
};

export const statusStyles: Record<ReservationStatus, StatusStyle> = {
    confirmed: { label: 'Confirmed', className: 'bg-amber-50 text-amber-700' },
    checked_in: { label: 'Checked in', className: 'bg-emerald-50 text-emerald-700' },
    checked_out: { label: 'Checked out', className: 'bg-slate-100 text-slate-600' },
    cancelled: { label: 'Cancelled', className: 'bg-rose-50 text-rose-700' },
    no_show: { label: 'No-show', className: 'bg-rose-50 text-rose-700' },
};

const shortDate = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });
const weekday = new Intl.DateTimeFormat('en-US', { weekday: 'short', timeZone: 'UTC' });

function utcDate(isoDate: string): Date {
    return new Date(`${isoDate}T00:00:00Z`);
}

export function formatDay(isoDate: string): string {
    return shortDate.format(utcDate(isoDate));
}

export function formatWeekday(isoDate: string): string {
    return weekday.format(utcDate(isoDate));
}
