<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Housekeeping\AssignHousekeeper;
use App\Actions\Housekeeping\UpdateRoomReadiness;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignHousekeeperRequest;
use App\Http\Requests\UpdateRoomReadinessRequest;
use App\Http\Resources\HousekeepingRoomResource;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class HousekeepingController extends Controller
{
    /**
     * Rooms by number with their readiness. Housekeepers only see rooms assigned to them. `next` lists the readiness
     * values you may set; managers also get `housekeepers`, the active housekeepers rooms can be assigned to.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        return HousekeepingRoomResource::collection(Room::with(['roomType', 'housekeeper'])->visibleInHousekeepingTo($user)->orderBy('number')->paginate(100))
            ->additional(['housekeepers' => $user->role === Role::Manager ? User::assignableHousekeepers() : []]);
    }

    /**
     * Set a room's readiness. Housekeepers may only move their own rooms Dirty → Cleaning → Clean.
     */
    public function updateReadiness(UpdateRoomReadinessRequest $request, UpdateRoomReadiness $updateReadiness, Room $room): HousekeepingRoomResource
    {
        $room = $updateReadiness->handle($request->user(), $room, RoomReadiness::from($request->validated('readiness')));

        return new HousekeepingRoomResource($room->load(['roomType', 'housekeeper']));
    }

    /**
     * Assign a room to an active housekeeper, or unassign it with `housekeeper_id: null`. Managers only.
     */
    public function assign(AssignHousekeeperRequest $request, AssignHousekeeper $assignHousekeeper, Room $room): HousekeepingRoomResource
    {
        $room = $assignHousekeeper->handle($request->user(), $room, $request->validated('housekeeper_id'));

        return new HousekeepingRoomResource($room->loadMissing('roomType'));
    }
}
