<?php

namespace App\Http\Controllers;

use App\Actions\Housekeeping\AssignHousekeeper;
use App\Actions\Housekeeping\UpdateRoomReadiness;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Http\Requests\AssignHousekeeperRequest;
use App\Http\Requests\UpdateRoomReadinessRequest;
use App\Http\Resources\HousekeepingRoomResource;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HousekeepingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $isManager = $user->role === Role::Manager;

        return Inertia::render('housekeeping', [
            'can_assign' => $isManager,
            'housekeepers' => $isManager ? User::assignableHousekeepers() : [],
            'rooms' => HousekeepingRoomResource::collection(Room::with(['roomType', 'housekeeper'])->visibleInHousekeepingTo($user)->orderBy('number')->get())->resolve(),
        ]);
    }

    public function updateReadiness(UpdateRoomReadinessRequest $request, UpdateRoomReadiness $updateReadiness, Room $room): RedirectResponse
    {
        $updateReadiness->handle($request->user(), $room, RoomReadiness::from($request->validated('readiness')));

        return back();
    }

    public function assign(AssignHousekeeperRequest $request, AssignHousekeeper $assignHousekeeper, Room $room): RedirectResponse
    {
        $assignHousekeeper->handle($request->user(), $room, $request->validated('housekeeper_id'));

        return back();
    }
}
