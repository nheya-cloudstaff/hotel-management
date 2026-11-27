<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Http\Requests\AssignHousekeeperRequest;
use App\Http\Requests\UpdateRoomReadinessRequest;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
            'housekeepers' => $isManager
                ? User::active()->where('role', Role::Housekeeper)->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])
                : [],
            'rooms' => Room::with(['roomType', 'housekeeper'])
                ->when($user->role === Role::Housekeeper, fn ($query) => $query->where('housekeeper_id', $user->id))
                ->orderBy('number')
                ->get()
                ->map(fn (Room $room) => [
                    'id' => $room->id,
                    'number' => $room->number,
                    'room_type' => $room->roomType->name,
                    'housekeeper' => $room->housekeeper?->only(['id', 'name']),
                    'readiness' => $room->readiness->value,
                    'next' => array_map(fn (RoomReadiness $readiness) => $readiness->value, $room->readinessTargetsFor($user)),
                ]),
        ]);
    }

    public function updateReadiness(UpdateRoomReadinessRequest $request, Room $room): RedirectResponse
    {
        $target = RoomReadiness::from($request->validated('readiness'));

        DB::transaction(function () use ($request, $room, $target) {
            $locked = Room::lockForUpdate()->findOrFail($room->id);

            if (! in_array($target, $locked->readinessTargetsFor($request->user()), true)) {
                throw ValidationException::withMessages([
                    'readiness' => "Room {$locked->number} cannot be marked {$target->value} while it is {$locked->readiness->value}.",
                ]);
            }

            $locked->update(['readiness' => $target]);
        });

        ActivityLog::record($request->user(), "Room {$room->number} marked {$target->value} by {$request->user()->name}.");

        return back();
    }

    public function assign(AssignHousekeeperRequest $request, Room $room): RedirectResponse
    {
        $housekeeper = DB::transaction(function () use ($request, $room) {
            $id = $request->validated('housekeeper_id');

            // Re-check under a lock: the housekeeper may have been deactivated or moved since validation.
            $housekeeper = $id === null ? null : User::whereKey($id)->lockForUpdate()->first();
            if ($id !== null && ($housekeeper === null || ! $housekeeper->isActive() || $housekeeper->role !== Role::Housekeeper)) {
                throw ValidationException::withMessages(['housekeeper_id' => 'Rooms can only be assigned to active housekeepers.']);
            }

            $room->update(['housekeeper_id' => $housekeeper?->id]);

            return $housekeeper;
        });

        ActivityLog::record($request->user(), $housekeeper
            ? "{$request->user()->name} assigned room {$room->number} to {$housekeeper->name}."
            : "{$request->user()->name} unassigned room {$room->number}.");

        return back();
    }
}
