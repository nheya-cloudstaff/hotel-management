<?php

namespace App\Actions\NightAudit;

use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Models\ActivityLog;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Marks a confirmed arrival due on the business date as a no-show, freeing its nights and removing its room charge.
 */
class MarkNoShow
{
    public function __construct(private ReservationGuard $guard) {}

    public function handle(User $actor, Reservation $reservation): Reservation
    {
        $reservation = DB::transaction(function () use ($reservation) {
            $locked = $this->guard->lockFor($reservation, ReservationAction::NoShow);
            $locked->update(['status' => ReservationStatus::NoShow]);
            $locked->removeRoomCharge();

            return $locked;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, "{$actor->name} marked {$reservation->guest->name} (room {$reservation->room->number}) as a no-show.");

        return $reservation;
    }
}
