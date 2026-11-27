import InputError from '@/components/input-error';
import { StatusPill, type StatusStyle } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

type SyncStatus = 'pending' | 'synced' | 'retry_required';

interface Settings {
    base_url: string | null;
    enabled: boolean;
    api_key_set: boolean;
    webhook_secret_set: boolean;
}

interface RoomTypeMapping {
    id: number;
    name: string;
    listing_id: string | null;
    mapped: boolean;
}

interface SyncEventRow {
    id: number;
    reference: string;
    direction: 'outbound' | 'inbound';
    event: string;
    room_type: string | null;
    status: SyncStatus;
    attempts: number;
    last_error: string | null;
    retryable: boolean;
    created_at: string;
}

const syncStatusStyles: Record<SyncStatus, StatusStyle> = {
    pending: { label: 'Pending', className: 'bg-amber-50 text-amber-700' },
    synced: { label: 'Synced', className: 'bg-emerald-50 text-emerald-700' },
    retry_required: { label: 'Retry required', className: 'bg-rose-50 text-rose-700' },
};

const mappingStyles: Record<'mapped' | 'unmapped', StatusStyle> = {
    mapped: { label: 'Mapped', className: 'bg-emerald-50 text-emerald-700' },
    unmapped: { label: 'Unmapped', className: 'bg-slate-100 text-slate-600' },
};

const timestamp = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' });

function SettingsForm({ settings }: { settings: Settings }) {
    const { data, setData, put, errors, processing, recentlySuccessful } = useForm({
        base_url: settings.base_url ?? '',
        api_key: '',
        webhook_secret: '',
        enabled: settings.enabled,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('channel-manager.settings'), {
            preserveScroll: true,
            onSuccess: () => setData((d) => ({ ...d, api_key: '', webhook_secret: '' })),
        });
    };

    return (
        <form onSubmit={submit} className="bg-card space-y-4 rounded-xl border p-5">
            <h2 className="text-lg font-semibold">Connection</h2>
            <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-2">
                    <Label htmlFor="base_url">Base URL</Label>
                    <Input
                        id="base_url"
                        type="url"
                        value={data.base_url}
                        onChange={(e) => setData('base_url', e.target.value)}
                        placeholder="https://api.suitescape.ph"
                    />
                    <InputError message={errors.base_url} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="api_key">API key</Label>
                    <Input
                        id="api_key"
                        type="password"
                        autoComplete="off"
                        value={data.api_key}
                        onChange={(e) => setData('api_key', e.target.value)}
                        placeholder={settings.api_key_set ? 'Saved — leave blank to keep' : 'Not set'}
                    />
                    <InputError message={errors.api_key} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="webhook_secret">Webhook secret</Label>
                    <Input
                        id="webhook_secret"
                        type="password"
                        autoComplete="off"
                        value={data.webhook_secret}
                        onChange={(e) => setData('webhook_secret', e.target.value)}
                        placeholder={settings.webhook_secret_set ? 'Saved — leave blank to keep' : 'Not set'}
                    />
                    <InputError message={errors.webhook_secret} />
                </div>
            </div>
            <div className="flex items-center gap-2">
                <Checkbox id="enabled" checked={data.enabled} onCheckedChange={(checked) => setData('enabled', checked === true)} />
                <Label htmlFor="enabled">Enable Suitescape PH sync</Label>
            </div>
            <div className="flex items-center gap-3">
                <Button disabled={processing}>Save connection</Button>
                {recentlySuccessful && <p className="text-muted-foreground text-sm">Saved.</p>}
            </div>
        </form>
    );
}

function MappingRow({ roomType }: { roomType: RoomTypeMapping }) {
    const [listing, setListing] = useState(roomType.listing_id ?? '');

    const save = () => router.put(route('room-types.listing.update', roomType.id), { listing_id: listing.trim() || null }, { preserveScroll: true });

    return (
        <tr className="border-b last:border-0">
            <td className="px-5 py-3 font-semibold">{roomType.name}</td>
            <td className="px-5 py-3">
                <Input
                    value={listing}
                    onChange={(e) => setListing(e.target.value)}
                    placeholder="e.g. SSP-HARBOR-DQ"
                    aria-label={`Listing for ${roomType.name}`}
                    className="w-56"
                />
            </td>
            <td className="px-5 py-3">
                <StatusPill {...mappingStyles[roomType.mapped ? 'mapped' : 'unmapped']} />
            </td>
            <td className="px-5 py-3 text-right">
                <Button variant="outline" size="sm" onClick={save} disabled={listing.trim() === (roomType.listing_id ?? '')}>
                    Save
                </Button>
            </td>
        </tr>
    );
}

export default function ChannelManager({
    settings,
    room_types: roomTypes,
    sync_events: syncEvents,
}: {
    settings: Settings;
    room_types: RoomTypeMapping[];
    sync_events: SyncEventRow[];
}) {
    const { property, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const retry = (event: SyncEventRow) => router.post(route('sync-events.retry', event.id), {}, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title="Channel manager" />
            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">Channel manager</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {property.name} · Suitescape PH {settings.enabled ? 'connected' : 'disabled'}
                    </p>
                </div>

                {(errors.listing_id || errors.sync_event) && (
                    <p className="rounded-md bg-rose-50 px-4 py-3 text-sm text-rose-700">{errors.listing_id ?? errors.sync_event}</p>
                )}

                <SettingsForm settings={settings} />

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">Room type mapping</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Room type</th>
                                    <th className="px-5 py-3 font-medium">Marketplace listing</th>
                                    <th className="px-5 py-3 font-medium">Status</th>
                                    <th className="px-5 py-3 font-medium">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {roomTypes.map((roomType) => (
                                    <MappingRow key={`${roomType.id}-${roomType.listing_id}`} roomType={roomType} />
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="bg-card rounded-xl border">
                    <h2 className="border-b p-5 text-lg font-semibold">Sync activity</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr className="border-b">
                                    <th className="px-5 py-3 font-medium">Reference</th>
                                    <th className="px-5 py-3 font-medium">Event</th>
                                    <th className="px-5 py-3 font-medium">Room type</th>
                                    <th className="px-5 py-3 font-medium">Status</th>
                                    <th className="px-5 py-3 font-medium">Queued</th>
                                    <th className="px-5 py-3 font-medium">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {syncEvents.map((event) => (
                                    <tr key={event.id} className="border-b last:border-0">
                                        <td className="px-5 py-3 font-mono text-xs">{event.reference}</td>
                                        <td className="px-5 py-3">
                                            {event.event}
                                            <div className="text-muted-foreground text-xs">
                                                {event.direction === 'inbound' ? 'From Suitescape PH' : 'To Suitescape PH'}
                                            </div>
                                        </td>
                                        <td className="px-5 py-3">{event.room_type ?? '—'}</td>
                                        <td className="px-5 py-3">
                                            <StatusPill {...syncStatusStyles[event.status]} />
                                            {event.last_error && (
                                                <div className="text-muted-foreground mt-1 max-w-xs truncate text-xs" title={event.last_error}>
                                                    {event.last_error}
                                                </div>
                                            )}
                                        </td>
                                        <td className="text-muted-foreground px-5 py-3">{timestamp.format(new Date(event.created_at))}</td>
                                        <td className="px-5 py-3 text-right">
                                            {event.retryable && (
                                                <Button variant="outline" size="sm" onClick={() => retry(event)}>
                                                    Retry sync
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {syncEvents.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="text-muted-foreground px-5 py-8 text-center">
                                            No sync activity yet.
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
