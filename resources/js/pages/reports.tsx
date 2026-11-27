import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { businessDateStatusStyles, type BusinessDateStatus } from '@/lib/business-date';
import { formatPeso } from '@/lib/money';
import { formatDay } from '@/lib/reservations';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';

interface DailyReport {
    status: BusinessDateStatus;
    physical_rooms: number;
    sellable_rooms: number;
    rooms_occupied: number;
    arrivals: number;
    departures: number;
    payments_taken: number;
}

export default function Reports({
    date,
    business_date: businessDate,
    closed_dates: closedDates,
    report,
}: {
    date: string;
    business_date: string;
    closed_dates: string[];
    report: DailyReport | null;
}) {
    const { property } = usePage<SharedData>().props;
    const show = (value: string) => router.get(route('reports'), value ? { date: value } : {}, { preserveState: true, replace: true });
    const occupancy = report && report.sellable_rooms > 0 ? Math.round((report.rooms_occupied / report.sellable_rooms) * 100) : 0;

    const metrics: [string, string][] = report
        ? [
              ['Physical rooms', String(report.physical_rooms)],
              ['Sellable rooms', String(report.sellable_rooms)],
              ['Occupancy', `${occupancy}% (${report.rooms_occupied} of ${report.sellable_rooms})`],
              ['Arrivals', String(report.arrivals)],
              ['Departures', String(report.departures)],
              ['Payments taken', formatPeso(report.payments_taken)],
          ]
        : [];

    return (
        <AppLayout>
            <Head title="Reports" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">Reports</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {property.name} · {property.business_date}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Input
                            type="date"
                            value={date}
                            max={businessDate}
                            onChange={(e) => show(e.target.value)}
                            aria-label="Report date"
                            className="w-44"
                        />
                        {report && (
                            <Button variant="outline" asChild>
                                <a href={route('reports.export', { date })}>Export CSV</a>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="bg-card rounded-xl border">
                    <div className="flex items-center gap-3 border-b p-5">
                        <h2 className="text-lg font-semibold">Daily operations summary · {formatDay(date)}</h2>
                        {report && <StatusPill {...businessDateStatusStyles[report.status]} />}
                    </div>
                    {report ? (
                        <dl className="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
                            {metrics.map(([label, value]) => (
                                <div key={label} className="rounded-lg border p-4">
                                    <dt className="text-muted-foreground text-sm">{label}</dt>
                                    <dd className="mt-1 text-2xl font-bold">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    ) : (
                        <p className="text-muted-foreground p-8 text-center text-sm">
                            No report for this date. Pick a closed date or the current business date.
                        </p>
                    )}
                </div>

                {closedDates.length > 0 && (
                    <div className="bg-card rounded-xl border p-5">
                        <h2 className="mb-3 text-lg font-semibold">Closed dates</h2>
                        <div className="flex flex-wrap gap-2">
                            {closedDates.map((closed) => (
                                <Button key={closed} variant={closed === date ? 'default' : 'outline'} size="sm" onClick={() => show(closed)}>
                                    {formatDay(closed)}
                                </Button>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
