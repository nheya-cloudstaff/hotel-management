<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Channel\MapRoomTypeListing;
use App\Actions\Channel\RetrySync;
use App\Actions\Channel\UpdateChannelSettings;
use App\Enums\SyncStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateChannelSettingsRequest;
use App\Http\Requests\UpdateRoomTypeListingRequest;
use App\Http\Resources\ChannelSettingsResource;
use App\Http\Resources\RoomTypeListingResource;
use App\Http\Resources\SyncEventResource;
use App\Models\ChannelSetting;
use App\Models\RoomType;
use App\Models\SyncEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChannelManagerController extends Controller
{
    /**
     * The Suitescape PH connection (secrets are never returned), room type mappings, and sync activity: failed syncs
     * first, then newest, paginated with `?page=`.
     */
    public function show(Request $request): JsonResource
    {
        $events = SyncEvent::with('roomType')
            ->orderByRaw('status = ? desc', [SyncStatus::RetryRequired->value])
            ->latest('id')
            ->paginate(25);

        return JsonResource::make([
            'settings' => (new ChannelSettingsResource(ChannelSetting::current()))->resolve(),
            'room_types' => RoomTypeListingResource::collection(RoomType::orderBy('name')->get())->resolve(),
            'sync_events' => SyncEventResource::collection($events)->response($request)->getData(true),
        ]);
    }

    /**
     * Save the connection. A blank `api_key` or `webhook_secret` keeps the stored value.
     */
    public function updateSettings(UpdateChannelSettingsRequest $request, UpdateChannelSettings $updateSettings): JsonResource
    {
        $settings = $updateSettings->handle($request->user(), $request->validated());

        return JsonResource::make(['settings' => (new ChannelSettingsResource($settings))->resolve()]);
    }

    /**
     * Map a room type to a listing, or unmap it with `listing_id: null`. Mapping pushes its availability and rate.
     */
    public function updateListing(UpdateRoomTypeListingRequest $request, MapRoomTypeListing $mapListing, RoomType $roomType): RoomTypeListingResource
    {
        return new RoomTypeListingResource($mapListing->handle($request->user(), $roomType, $request->validated('listing_id')));
    }

    /**
     * Queue a failed or stuck sync again. The channel must be enabled.
     */
    public function retry(Request $request, RetrySync $retrySync, SyncEvent $syncEvent): SyncEventResource
    {
        return new SyncEventResource($retrySync->handle($request->user(), $syncEvent)->load('roomType'));
    }
}
