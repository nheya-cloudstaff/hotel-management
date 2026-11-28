<?php

namespace App\Services;

use App\Enums\ReservationAction;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Re-checks lifecycle and availability rules under row locks so concurrent requests cannot both pass.
 * Call these inside a DB transaction run with ReservationGuard::ATTEMPTS: the lock paths can
 * deadlock against each other (e.g. a booking scanning a room while a check-in holds a stay in it),
 * and Laravel retries the transaction when InnoDB picks it as the deadlock victim.
 */
class ReservationGuard
{
    public const ATTEMPTS = 3;

    public function lockFor(Reservation $reservation, ReservationAction $action): Reservation
    {
        $businessDate = $this->holdBusinessDate();
        $locked = Reservation::lockForUpdate()->findOrFail($reservation->id);
        // Lock the room too so readiness checks (check-in) and room updates (check-out) see current data.
        $locked->setRelation('room', Room::lockForUpdate()->findOrFail($locked->room_id));
        // Plain reads only after the locks, so the snapshot includes a night audit close we waited on.
        $locked->load('guest');

        $blocker = $locked->blocker($action, $businessDate);

        if ($blocker !== null) {
            throw ValidationException::withMessages(['reservation' => $blocker]);
        }

        return $locked;
    }

    /**
     * Lock the reservation and fail unless the payment is no more than the current balance.
     */
    public function lockForPayment(Reservation $reservation, int $amount): Reservation
    {
        $this->holdBusinessDate();
        $locked = Reservation::with(['guest', 'room'])->lockForUpdate()->findOrFail($reservation->id);
        $balance = $locked->balance();

        if ($amount > $balance) {
            throw ValidationException::withMessages([
                'amount' => $balance > 0 ? 'The amount cannot be more than the balance of '.Money::peso($balance).'.' : 'This folio has no balance due.',
            ]);
        }

        return $locked;
    }

    public function lockRoom(int $roomId, string $checkIn, string $checkOut, ?int $ignoreReservationId = null): Room
    {
        $this->holdBusinessDate();
        $room = Room::lockForUpdate()->findOrFail($roomId);
        $conflict = Reservation::roomConflict($room, $checkIn, $checkOut, $ignoreReservationId);

        if ($conflict !== null) {
            throw ValidationException::withMessages(['room_id' => $conflict]);
        }

        return $room;
    }

    /**
     * Shared-lock the property row and return the business date. The night audit close locks it exclusively,
     * so stay changes and payments never straddle a close (a booking committed mid-close could otherwise miss
     * the pending-arrivals check). Always taken first: property, then reservation, then room.
     */
    public function holdBusinessDate(): Carbon
    {
        $property = Property::query()->sharedLock()->first();

        if ($property === null) {
            // Fresh install: create the row (no snapshot concern, the table was empty), then lock it.
            Property::current();
            $property = Property::query()->sharedLock()->firstOrFail();
        }

        return $property->business_date;
    }
}
