<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationStatus;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationGuard;
use Illuminate\Support\Facades\DB;

/**
 * Books a room for a guest: availability under the room lock, the room charge, and the activity entry.
 */
class CreateReservation
{
    public function __construct(private ReservationGuard $guard) {}

    /**
     * @param  array{guest_name: string, room_id: int, check_in: string, check_out: string, source: string}  $data
     */
    public function handle(User $actor, array $data): Reservation
    {
        $reservation = DB::transaction(function () use ($data) {
            $this->guard->lockRoom($data['room_id'], $data['check_in'], $data['check_out']);
            $guest = Guest::findOrCreateByName($data['guest_name']);

            $reservation = $guest->reservations()->create([
                'room_id' => $data['room_id'],
                'check_in' => $data['check_in'],
                'check_out' => $data['check_out'],
                'source' => $data['source'],
                'status' => ReservationStatus::Confirmed,
            ]);
            $reservation->postRoomCharge();

            return $reservation;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($actor, sprintf(
            '%s created a reservation for %s in room %s (%s – %s).',
            $actor->name,
            $reservation->guest->name,
            $reservation->room->number,
            $reservation->check_in->format('M j'),
            $reservation->check_out->format('M j'),
        ));

        return $reservation;
    }
}
