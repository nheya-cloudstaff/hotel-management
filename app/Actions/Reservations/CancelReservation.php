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
 * Cancels a confirmed stay, freeing its nights and removing its room charge.
 */
class CancelReservation
{
    public function __construct(private ReservationGuard $guard) {}

    public function handle(User $actor, Reservation $reservation): Reservation
    {
        $reservation = DB::transaction(function () use ($reservation) {
            $locked = $this->guard->lockFor($reservation, ReservationAction::Cancel);
            $locked->update(['status' => ReservationStatus::Cancelled]);
            $locked->removeRoomCharge();

            return $locked;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, sprintf(
            '%s cancelled the reservation for %s in room %s (%s – %s).',
            $actor->name,
            $reservation->guest->name,
            $reservation->room->number,
            $reservation->check_in->format('M j'),
            $reservation->check_out->format('M j'),
        ));

        return $reservation;
    }
}
