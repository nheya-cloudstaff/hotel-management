import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type SettingsForm = {
    name: string;
    location: string;
    timezone: string;
    currency: string;
    check_in_time: string;
    checkout_time: string;
    notify_new_bookings: boolean;
    notify_housekeeping_updates: boolean;
    notify_sync_exceptions: boolean;
};

type TextField = 'name' | 'location' | 'timezone' | 'currency' | 'check_in_time' | 'checkout_time';
type NotificationField = 'notify_new_bookings' | 'notify_housekeeping_updates' | 'notify_sync_exceptions';

const textFields: { field: TextField; label: string; type?: string }[] = [
    { field: 'name', label: 'Property name' },
    { field: 'location', label: 'Location' },
    { field: 'timezone', label: 'Time zone' },
    { field: 'currency', label: 'Currency' },
    { field: 'check_in_time', label: 'Check-in', type: 'time' },
    { field: 'checkout_time', label: 'Checkout', type: 'time' },
];

const notificationFields: { field: NotificationField; label: string }[] = [
    { field: 'notify_new_bookings', label: 'New bookings' },
    { field: 'notify_housekeeping_updates', label: 'Housekeeping updates' },
    { field: 'notify_sync_exceptions', label: 'Sync exceptions' },
];

export default function PropertySettings({ settings }: { settings: SettingsForm & { business_date: string } }) {
    const { property } = usePage<SharedData>().props;
    const { business_date, ...initial } = settings;
    const { data, setData, put, errors, processing, recentlySuccessful } = useForm<SettingsForm>(initial);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        put(route('property-settings.update'), { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title="Settings" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">Settings</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {property.name} · {property.business_date}
                    </p>
                </div>

                <form onSubmit={submit} className="bg-card max-w-3xl space-y-6 rounded-xl border p-6">
                    <h2 className="text-lg font-semibold">Property settings</h2>

                    <div className="grid gap-4 sm:grid-cols-2">
                        {textFields.map(({ field, label, type }) => (
                            <div key={field} className="grid gap-2">
                                <Label htmlFor={field}>{label}</Label>
                                <Input
                                    id={field}
                                    type={type ?? 'text'}
                                    value={data[field]}
                                    onChange={(e) => setData(field, e.target.value)}
                                    required
                                />
                                <InputError message={errors[field]} />
                            </div>
                        ))}

                        <div className="grid gap-2">
                            <Label htmlFor="business_date">Business date</Label>
                            <Input id="business_date" type="date" value={business_date} disabled />
                            <p className="text-muted-foreground text-xs">Advanced by the night audit.</p>
                        </div>
                    </div>

                    <fieldset className="grid gap-3">
                        <legend className="mb-2 text-sm font-medium">Notifications</legend>
                        {notificationFields.map(({ field, label }) => (
                            <div key={field} className="flex items-center gap-2">
                                <Checkbox id={field} checked={data[field]} onCheckedChange={(checked) => setData(field, checked === true)} />
                                <Label htmlFor={field}>{label}</Label>
                            </div>
                        ))}
                    </fieldset>

                    <div className="flex items-center gap-4">
                        <Button disabled={processing}>Save settings</Button>
                        <Transition
                            show={recentlySuccessful}
                            enter="transition ease-in-out"
                            enterFrom="opacity-0"
                            leave="transition ease-in-out"
                            leaveTo="opacity-0"
                        >
                            <p className="text-sm text-neutral-600">Saved</p>
                        </Transition>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
