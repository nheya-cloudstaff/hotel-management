<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationAction;
use App\Models\ActivityLog;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Changes a confirmed stay's room or dates under the lifecycle and availability rules, and re-posts its charge.
 */
class UpdateReservation
{
    public function __construct(private ReservationGuard $guard) {}

    /**
     * @param  array{room_id: int, check_in: string, check_out: string}  $data
     */
    public function handle(User $actor, Reservation $reservation, array $data): Reservation
    {
        $reservation = DB::transaction(function () use ($reservation, $data) {
            $locked = $this->guard->lockFor($reservation, ReservationAction::Edit);
            $this->guard->lockRoom($data['room_id'], $data['check_in'], $data['check_out'], $locked->id);
            $locked->update($data);
            $locked->postRoomCharge();

            return $locked->load('room');
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, sprintf(
            '%s changed the reservation for %s to room %s (%s – %s).',
            $actor->name,
            $reservation->guest->name,
            $reservation->room->number,
            $reservation->check_in->format('M j'),
            $reservation->check_out->format('M j'),
        ));

        return $reservation;
    }
}
