<?php

namespace App\Http\Requests\Concerns;

use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Validation\Validator;

trait ValidatesRoomAvailability
{
    /**
     * Reject an out-of-service room or one already booked for any of the requested nights.
     */
    protected function ensureRoomIsAvailable(Validator $validator, ?Reservation $ignore = null): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $conflict = Reservation::roomConflict(
            Room::findOrFail($this->integer('room_id')),
            $this->input('check_in'),
            $this->input('check_out'),
            $ignore?->id,
        );

        if ($conflict !== null) {
            $validator->errors()->add('room_id', $conflict);
        }
    }
}
