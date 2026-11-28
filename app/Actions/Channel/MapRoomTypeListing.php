<?php

namespace App\Actions\Channel;

use App\Models\ActivityLog;
use App\Models\RoomType;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Maps a room type to a Suitescape PH listing, or unmaps it. The RoomTypeObserver queues a full push once mapped.
 */
class MapRoomTypeListing
{
    public function handle(User $actor, RoomType $roomType, ?string $listing): RoomType
    {
        try {
            $locked = DB::transaction(function () use ($roomType, $listing) {
                // Update the current row, not the route-bound copy: Eloquent skips writes it thinks are no-ops.
                $locked = RoomType::lockForUpdate()->findOrFail($roomType->id);
                $locked->update(['listing_id' => $listing]);

                return $locked;
            }, ReservationGuard::ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            // Another request mapped the same listing between validation and the update.
            throw ValidationException::withMessages(['listing_id' => 'Another room type is already mapped to this listing.']);
        }

        ActivityLog::record($actor, $listing
            ? "{$actor->name} mapped {$locked->name} to Suitescape PH listing {$listing}."
            : "{$actor->name} unmapped {$locked->name} from Suitescape PH.");

        return $locked;
    }
}
