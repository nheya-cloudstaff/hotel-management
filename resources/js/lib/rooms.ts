import { type StatusStyle } from '@/components/status-pill';

export type Readiness = 'clean' | 'dirty' | 'cleaning' | 'inspected';

export const readinessStyles: Record<Readiness, StatusStyle> = {
    clean: { label: 'Clean', className: 'bg-emerald-50 text-emerald-700' },
    dirty: { label: 'Dirty', className: 'bg-rose-50 text-rose-700' },
    cleaning: { label: 'Cleaning', className: 'bg-amber-50 text-amber-700' },
    inspected: { label: 'Inspected', className: 'bg-blue-50 text-blue-700' },
};
