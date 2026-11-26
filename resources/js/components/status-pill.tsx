import { cn } from '@/lib/utils';

export interface StatusStyle {
    label: string;
    className: string;
}

export function StatusPill({ label, className }: StatusStyle) {
    return <span className={cn('rounded-full px-2.5 py-1 text-xs font-medium', className)}>{label}</span>;
}
