import InputError from '@/components/input-error';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { paymentMethodLabels, type FolioTotals, type PaymentMethod } from '@/lib/folio';
import { formatPeso } from '@/lib/money';
import { formatDay, statusStyles, type ReservationStatus } from '@/lib/reservations';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface FolioEntry {
    id: number;
    type: 'room_charge' | 'payment';
    description: string;
    method: PaymentMethod | null;
    reference: string | null;
    amount: number;
    posted_on: string;
}

interface Folio extends FolioTotals {
    id: number;
    guest: string;
    room: string;
    check_in: string;
    check_out: string;
    status: ReservationStatus;
    entries: FolioEntry[];
}

function RecordPaymentDialog({ folio }: { folio: Folio }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, errors, processing, reset, clearErrors } = useForm({
        amount: '',
        method: 'cash',
        reference: '',
    });

    const changeOpen = (next: boolean) => {
        setOpen(next);
        if (!next) {
            reset();
            clearErrors();
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('cashiering.payments.store', folio.id), { preserveScroll: true, onSuccess: () => changeOpen(false) });
    };

    return (
        <Dialog open={open} onOpenChange={changeOpen}>
            <DialogTrigger asChild>
                <Button disabled={folio.balance <= 0}>Record payment</Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Record payment</DialogTitle>
                    </DialogHeader>
                    <p className="text-muted-foreground text-sm">Balance due: {formatPeso(folio.balance)}</p>

                    <div className="grid gap-2">
                        <Label htmlFor="amount">Amount (₱)</Label>
                        <Input
                            id="amount"
                            type="number"
                            min="0.01"
                            step="0.01"
                            max={folio.balance / 100}
                            value={data.amount}
                            onChange={(e) => setData('amount', e.target.value)}
                            required
                        />
                        <InputError message={errors.amount} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="method">Method</Label>
                        <Select value={data.method} onValueChange={(value) => setData('method', value)}>
                            <SelectTrigger id="method">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {(Object.keys(paymentMethodLabels) as PaymentMethod[]).map((method) => (
                                    <SelectItem key={method} value={method}>
                                        {paymentMethodLabels[method]}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.method} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="reference">Reference (optional)</Label>
                        <Input id="reference" value={data.reference} onChange={(e) => setData('reference', e.target.value)} maxLength={100} />
                        <InputError message={errors.reference} />
                    </div>

                    <DialogFooter>
                        <Button disabled={processing}>Save payment</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function FolioPage({ folio }: { folio: Folio }) {
    return (
        <AppLayout>
            <Head title={`Folio · ${folio.guest}`} />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Link href={route('cashiering')} className="text-muted-foreground text-sm hover:underline">
                            ‹ Cashiering
                        </Link>
                        <h1 className="mt-1 text-3xl font-bold tracking-tight">{folio.guest}</h1>
                        <p className="text-muted-foreground mt-1 flex items-center gap-2 text-sm">
                            Room {folio.room} · {formatDay(folio.check_in)} – {formatDay(folio.check_out)}
                            <StatusPill {...statusStyles[folio.status]} />
                        </p>
                    </div>
                    <RecordPaymentDialog folio={folio} />
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    {[
                        ['Room charges', folio.charges],
                        ['Payments', folio.payments],
                        ['Balance', folio.balance],
                    ].map(([label, amount]) => (
                        <div key={label} className="bg-card rounded-xl border p-5">
                            <div className="text-muted-foreground text-sm">{label}</div>
                            <div className="mt-1 text-2xl font-bold">{formatPeso(amount as number)}</div>
                        </div>
                    ))}
                </div>

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">Line items</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Date</th>
                                    <th className="px-5 py-3 font-medium">Description</th>
                                    <th className="px-5 py-3 font-medium">Reference</th>
                                    <th className="px-5 py-3 text-right font-medium">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                {folio.entries.map((entry) => (
                                    <tr key={entry.id} className="border-b last:border-0">
                                        <td className="px-5 py-3">{formatDay(entry.posted_on)}</td>
                                        <td className="px-5 py-3">{entry.description}</td>
                                        <td className="text-muted-foreground px-5 py-3">{entry.reference ?? '—'}</td>
                                        <td className={entry.type === 'payment' ? 'px-5 py-3 text-right text-emerald-700' : 'px-5 py-3 text-right'}>
                                            {entry.type === 'payment' ? `− ${formatPeso(entry.amount)}` : formatPeso(entry.amount)}
                                        </td>
                                    </tr>
                                ))}
                                {folio.entries.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="text-muted-foreground px-5 py-8 text-center">
                                            No line items.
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
