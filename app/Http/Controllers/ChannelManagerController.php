<?php

namespace App\Http\Controllers;

use App\Actions\Channel\MapRoomTypeListing;
use App\Actions\Channel\RetrySync;
use App\Actions\Channel\UpdateChannelSettings;
use App\Enums\SyncStatus;
use App\Http\Requests\UpdateChannelSettingsRequest;
use App\Http\Requests\UpdateRoomTypeListingRequest;
use App\Http\Resources\ChannelSettingsResource;
use App\Http\Resources\RoomTypeListingResource;
use App\Http\Resources\SyncEventResource;
use App\Models\ChannelSetting;
use App\Models\RoomType;
use App\Models\SyncEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChannelManagerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('channel-manager', [
            'settings' => (new ChannelSettingsResource(ChannelSetting::current()))->resolve(),
            'room_types' => RoomTypeListingResource::collection(RoomType::orderBy('name')->get())->resolve(),
            // Every failed sync stays listed (so it can be retried), followed by the 50 most recent others.
            'sync_events' => SyncEventResource::collection(
                SyncEvent::with('roomType')->where('status', SyncStatus::RetryRequired)->latest('id')->get()
                    ->concat(SyncEvent::with('roomType')->where('status', '!=', SyncStatus::RetryRequired)->latest('id')->limit(50)->get()),
            )->resolve(),
        ]);
    }

    public function updateSettings(UpdateChannelSettingsRequest $request, UpdateChannelSettings $updateSettings): RedirectResponse
    {
        $updateSettings->handle($request->user(), $request->validated());

        return back();
    }

    public function updateListing(UpdateRoomTypeListingRequest $request, MapRoomTypeListing $mapListing, RoomType $roomType): RedirectResponse
    {
        $mapListing->handle($request->user(), $roomType, $request->validated('listing_id'));

        return back();
    }

    public function retry(Request $request, RetrySync $retrySync, SyncEvent $syncEvent): RedirectResponse
    {
        $retrySync->handle($request->user(), $syncEvent);

        return back();
    }
}
