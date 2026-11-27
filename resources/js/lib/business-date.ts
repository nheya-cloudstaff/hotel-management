import { type StatusStyle } from '@/components/status-pill';

export type BusinessDateStatus = 'open' | 'closed';

export const businessDateStatusStyles: Record<BusinessDateStatus, StatusStyle> = {
    open: { label: 'Open', className: 'bg-emerald-50 text-emerald-700' },
    closed: { label: 'Closed', className: 'bg-slate-100 text-slate-600' },
};
