<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\CheckInReservation;
use App\Actions\Reservations\CheckOutReservation;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationDetailResource;
use App\Models\Reservation;
use Illuminate\Http\Request;

class ReservationStayController extends Controller
{
    /**
     * Check a confirmed arrival in. It must arrive on the business date and its room must be clean or inspected.
     */
    public function checkIn(Request $request, CheckInReservation $checkIn, Reservation $reservation): ReservationDetailResource
    {
        return $this->detail($checkIn->handle($request->user(), $reservation));
    }

    /**
     * Check out a checked-in stay with no balance due. The room becomes dirty.
     */
    public function checkOut(Request $request, CheckOutReservation $checkOut, Reservation $reservation): ReservationDetailResource
    {
        return $this->detail($checkOut->handle($request->user(), $reservation));
    }

    /**
     * Cancel a confirmed stay and remove its room charge.
     */
    public function cancel(Request $request, CancelReservation $cancel, Reservation $reservation): ReservationDetailResource
    {
        return $this->detail($cancel->handle($request->user(), $reservation));
    }

    private function detail(Reservation $reservation): ReservationDetailResource
    {
        return new ReservationDetailResource($reservation->loadMissing(['guest', 'room.roomType']));
    }
}
