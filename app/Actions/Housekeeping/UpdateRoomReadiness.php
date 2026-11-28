<?php

namespace App\Actions\Housekeeping;

use App\Enums\RoomReadiness;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a room's readiness, if the actor may make that move from the room's current state (checked under a row lock).
 */
class UpdateRoomReadiness
{
    public function handle(User $actor, Room $room, RoomReadiness $target): Room
    {
        $room = DB::transaction(function () use ($actor, $room, $target) {
            $locked = Room::lockForUpdate()->findOrFail($room->id);

            if (! in_array($target, $locked->readinessTargetsFor($actor), true)) {
                throw ValidationException::withMessages([
                    'readiness' => "Room {$locked->number} cannot be marked {$target->value} while it is {$locked->readiness->value}.",
                ]);
            }

            $locked->update(['readiness' => $target]);

            return $locked;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, "Room {$room->number} marked {$target->value} by {$actor->name}.");

        return $room;
    }
}
