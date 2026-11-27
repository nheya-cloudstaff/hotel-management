<?php

namespace App\Observers;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Suitescape\ChannelSync;

/**
 * Pushes availability when a stay starts or stops holding nights, or moves rooms or dates.
 */
class ReservationObserver
{
    public function __construct(private ChannelSync $sync) {}

    public function saved(Reservation $reservation): void
    {
        if (! $reservation->wasRecentlyCreated && ! $this->changesAvailability($reservation)) {
            return;
        }

        $roomIds = array_unique(array_filter([$reservation->room_id, $reservation->getPrevious()['room_id'] ?? null]));

        $this->sync->availabilityChanged(Room::whereIn('id', $roomIds)->pluck('room_type_id'));
    }

    private function changesAvailability(Reservation $reservation): bool
    {
        if ($reservation->wasChanged(['room_id', 'check_in', 'check_out'])) {
            return true;
        }

        if (! $reservation->wasChanged('status')) {
            return false;
        }

        $releasing = array_map(fn (ReservationStatus $status) => $status->value, ReservationStatus::releasingRoom());
        $previous = $reservation->getPrevious()['status'] ?? null;
        $previous = $previous instanceof ReservationStatus ? $previous->value : $previous;

        return in_array($previous, $releasing, true) !== in_array($reservation->status->value, $releasing, true);
    }
}
