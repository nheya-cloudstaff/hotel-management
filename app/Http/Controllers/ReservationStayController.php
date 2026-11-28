<?php

namespace App\Http\Controllers;

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\CheckInReservation;
use App\Actions\Reservations\CheckOutReservation;
use App\Models\Reservation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReservationStayController extends Controller
{
    public function checkIn(Request $request, CheckInReservation $checkIn, Reservation $reservation): RedirectResponse
    {
        $checkIn->handle($request->user(), $reservation);

        return back();
    }

    public function checkOut(Request $request, CheckOutReservation $checkOut, Reservation $reservation): RedirectResponse
    {
        $checkOut->handle($request->user(), $reservation);

        return back();
    }

    public function cancel(Request $request, CancelReservation $cancel, Reservation $reservation): RedirectResponse
    {
        $cancel->handle($request->user(), $reservation);

        return back();
    }
}
