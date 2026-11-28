<?php

namespace App\Http\Controllers;

use App\Enums\SyncStatus;
use App\Http\Requests\UpdateChannelSettingsRequest;
use App\Http\Requests\UpdateRoomTypeListingRequest;
use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Services\ReservationGuard;
use App\Services\Suitescape\ChannelSync;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ChannelManagerController extends Controller
{
    public function index(): Response
    {
        $settings = ChannelSetting::current();

        return Inertia::render('channel-manager', [
            'settings' => [
                'base_url' => $settings->base_url,
                'enabled' => $settings->enabled,
                'api_key_set' => $settings->hasApiKey(),
                'webhook_secret_set' => $settings->hasWebhookSecret(),
            ],
            'room_types' => RoomType::orderBy('name')->get()->map(fn (RoomType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'listing_id' => $type->listing_id,
                'mapped' => $type->listing_id !== null,
            ]),
            // Every failed sync stays listed (so it can be retried), followed by the 50 most recent others.
            'sync_events' => SyncEvent::with('roomType')->where('status', SyncStatus::RetryRequired)->latest('id')->get()
                ->concat(SyncEvent::with('roomType')->where('status', '!=', SyncStatus::RetryRequired)->latest('id')->limit(50)->get())
                ->map(fn (SyncEvent $event) => [
                    'id' => $event->id,
                    'reference' => $event->reference,
                    'direction' => $event->direction,
                    'event' => $event->event->value,
                    'room_type' => $event->roomType?->name,
                    'status' => $event->status->value,
                    'attempts' => $event->attempts,
                    'last_error' => $event->last_error,
                    'retryable' => $event->isRetryable(),
                    'created_at' => $event->created_at->toIso8601String(),
                ]),
        ]);
    }

    public function updateSettings(UpdateChannelSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $changes = ['base_url' => $data['base_url'] ?? null, 'enabled' => $data['enabled']];

        // Secrets are write-only: a blank field keeps the stored value.
        foreach (['api_key', 'webhook_secret'] as $secret) {
            if (filled($data[$secret] ?? null)) {
                $changes[$secret] = $data[$secret];
            }
        }

        // Locked, so a concurrent save can't leave a mix of two managers' forms (update() only writes dirty fields).
        DB::transaction(function () use ($changes) {
            $settings = ChannelSetting::query()->lockForUpdate()->firstOrFail();
            $settings->forgetUndecryptableSecrets();
            $settings->update($changes);
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($request->user(), "{$request->user()->name} updated the Suitescape PH channel settings.");

        return back();
    }

    public function updateListing(UpdateRoomTypeListingRequest $request, RoomType $roomType): RedirectResponse
    {
        $listing = $request->validated('listing_id');

        // The RoomTypeObserver queues a full push once the mapping is saved.
        try {
            DB::transaction(fn () => $roomType->update(['listing_id' => $listing]));
        } catch (UniqueConstraintViolationException) {
            // Another request mapped the same listing between validation and the update.
            throw ValidationException::withMessages(['listing_id' => 'Another room type is already mapped to this listing.']);
        }

        ActivityLog::record($request->user(), $listing
            ? "{$request->user()->name} mapped {$roomType->name} to Suitescape PH listing {$listing}."
            : "{$request->user()->name} unmapped {$roomType->name} from Suitescape PH.");

        return back();
    }

    public function retry(Request $request, ChannelSync $sync, SyncEvent $syncEvent): RedirectResponse
    {
        if (! ChannelSetting::current()->isActive()) {
            throw ValidationException::withMessages(['sync_event' => 'Enable the Suitescape PH channel before retrying.']);
        }

        if (! $sync->retry($syncEvent)) {
            throw ValidationException::withMessages(['sync_event' => 'Only failed or stuck syncs can be retried.']);
        }

        ActivityLog::record($request->user(), "{$request->user()->name} retried Suitescape PH sync {$syncEvent->reference}.");

        return back();
    }
}
