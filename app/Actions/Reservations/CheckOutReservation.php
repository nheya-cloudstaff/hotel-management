<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Enums\RoomReadiness;
use App\Models\ActivityLog;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Checks out a paid-up stay and marks its room dirty for housekeeping.
 */
class CheckOutReservation
{
    public function __construct(private ReservationGuard $guard) {}

    public function handle(User $actor, Reservation $reservation): Reservation
    {
        $reservation = DB::transaction(function () use ($reservation) {
            $locked = $this->guard->lockFor($reservation, ReservationAction::CheckOut);
            $locked->update(['status' => ReservationStatus::CheckedOut]);
            $locked->room->update(['readiness' => RoomReadiness::Dirty]);

            return $locked;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, "{$actor->name} checked out {$reservation->guest->name} from room {$reservation->room->number}.");

        return $reservation;
    }
}
