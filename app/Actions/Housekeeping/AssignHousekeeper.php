<?php

namespace App\Actions\Housekeeping;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assigns a room to an active housekeeper, or unassigns it when no housekeeper is given.
 */
class AssignHousekeeper
{
    public function handle(User $actor, Room $room, ?int $housekeeperId): Room
    {
        [$room, $housekeeper] = DB::transaction(function () use ($room, $housekeeperId) {
            // Re-check under a lock: the housekeeper may have been deactivated or moved since validation.
            // User before room, the same order staff changes use when they release a housekeeper's rooms.
            $housekeeper = $housekeeperId === null ? null : User::whereKey($housekeeperId)->lockForUpdate()->first();
            if ($housekeeperId !== null && ($housekeeper === null || ! $housekeeper->isActive() || $housekeeper->role !== Role::Housekeeper)) {
                throw ValidationException::withMessages(['housekeeper_id' => 'Rooms can only be assigned to active housekeepers.']);
            }

            // Write to the locked, current row: on a stale copy Eloquent could skip a change another manager just made.
            $locked = Room::lockForUpdate()->findOrFail($room->id);
            $locked->update(['housekeeper_id' => $housekeeper?->id]);

            return [$locked, $housekeeper];
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, $housekeeper
            ? "{$actor->name} assigned room {$room->number} to {$housekeeper->name}."
            : "{$actor->name} unassigned room {$room->number}.");

        return $room->setRelation('housekeeper', $housekeeper);
    }
}
