<?php

namespace App\Actions\Rooms;

use App\Models\ActivityLog;
use App\Models\RoomType;
use App\Models\User;
use App\Services\ReservationGuard;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Changes a room type's base rate. The RoomType observer pushes the new rate to Suitescape PH for mapped types.
 */
class UpdateRoomTypeRate
{
    public function handle(User $actor, RoomType $roomType, int $centavos): RoomType
    {
        [$locked, $previous] = DB::transaction(function () use ($roomType, $centavos) {
            // The locked row gives the true previous rate for the log, even with a concurrent change.
            $locked = RoomType::lockForUpdate()->findOrFail($roomType->id);
            $previous = $locked->base_rate;
            $locked->update(['base_rate' => $centavos]);

            return [$locked, $previous];
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, sprintf(
            '%s changed the %s rate from %s to %s.',
            $actor->name,
            $locked->name,
            Money::peso($previous),
            Money::peso($locked->base_rate),
        ));

        return $locked;
    }
}
