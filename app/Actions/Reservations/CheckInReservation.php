<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Models\ActivityLog;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Checks a confirmed arrival in on the business date, once its room is clean or inspected.
 */
class CheckInReservation
{
    public function __construct(private ReservationGuard $guard) {}

    public function handle(User $actor, Reservation $reservation): Reservation
    {
        $reservation = DB::transaction(function () use ($reservation) {
            $locked = $this->guard->lockFor($reservation, ReservationAction::CheckIn);
            $locked->update(['status' => ReservationStatus::CheckedIn]);

            return $locked;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, "{$actor->name} checked in {$reservation->guest->name} to room {$reservation->room->number}.");

        return $reservation;
    }
}
