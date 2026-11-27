import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type FolioTotals } from '@/lib/folio';
import { formatPeso } from '@/lib/money';
import { statusStyles, type ReservationStatus } from '@/lib/reservations';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

interface FolioRow extends FolioTotals {
    id: number;
    guest: string;
    room: string;
    status: ReservationStatus;
}

export default function Cashiering({ folios }: { folios: FolioRow[] }) {
    const { property } = usePage<SharedData>().props;

    return (
        <AppLayout>
            <Head title="Cashiering" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">Cashiering</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {property.name} · {property.business_date}
                    </p>
                </div>

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">Guest folios</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Guest</th>
                                    <th className="px-5 py-3 font-medium">Room charges</th>
                                    <th className="px-5 py-3 font-medium">Payments</th>
                                    <th className="px-5 py-3 font-medium">Balance</th>
                                    <th className="px-5 py-3 font-medium">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {folios.map((folio) => (
                                    <tr key={folio.id} className="border-b last:border-0">
                                        <td className="px-5 py-3">
                                            <div className="font-semibold">{folio.guest}</div>
                                            <div className="text-muted-foreground flex items-center gap-2 text-xs">
                                                Room {folio.room} <StatusPill {...statusStyles[folio.status]} />
                                            </div>
                                        </td>
                                        <td className="px-5 py-3">{formatPeso(folio.charges)}</td>
                                        <td className="px-5 py-3">{formatPeso(folio.payments)}</td>
                                        <td className={folio.balance > 0 ? 'px-5 py-3 font-semibold text-rose-700' : 'px-5 py-3 font-semibold'}>
                                            {formatPeso(folio.balance)}
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            <Button variant="outline" size="sm" asChild>
                                                <Link href={route('cashiering.show', folio.id)}>Open folio</Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                                {folios.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="text-muted-foreground px-5 py-8 text-center">
                                            No open folios.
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
