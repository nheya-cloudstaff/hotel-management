<?php

namespace App\Http\Controllers;

use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Enums\RoomReadiness;
use App\Models\ActivityLog;
use App\Models\Reservation;
use App\Services\ReservationGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReservationStayController extends Controller
{
    public function __construct(private ReservationGuard $guard) {}

    public function checkIn(Request $request, Reservation $reservation): RedirectResponse
    {
        $reservation = $this->transition($reservation, ReservationAction::CheckIn, function (Reservation $locked) {
            $locked->update(['status' => ReservationStatus::CheckedIn]);
        });

        ActivityLog::record($request->user(), "{$request->user()->name} checked in {$reservation->guest->name} to room {$reservation->room->number}.");

        return back();
    }

    public function checkOut(Request $request, Reservation $reservation): RedirectResponse
    {
        $reservation = $this->transition($reservation, ReservationAction::CheckOut, function (Reservation $locked) {
            $locked->update(['status' => ReservationStatus::CheckedOut]);
            $locked->room->update(['readiness' => RoomReadiness::Dirty]);
        });

        ActivityLog::record($request->user(), "{$request->user()->name} checked out {$reservation->guest->name} from room {$reservation->room->number}.");

        return back();
    }

    public function cancel(Request $request, Reservation $reservation): RedirectResponse
    {
        $reservation = $this->transition($reservation, ReservationAction::Cancel, function (Reservation $locked) {
            $locked->update(['status' => ReservationStatus::Cancelled]);
            $locked->removeRoomCharge();
        });

        ActivityLog::record($request->user(), sprintf(
            '%s cancelled the reservation for %s in room %s (%s – %s).',
            $request->user()->name,
            $reservation->guest->name,
            $reservation->room->number,
            $reservation->check_in->format('M j'),
            $reservation->check_out->format('M j'),
        ));

        return back();
    }

    /**
     * @param  callable(Reservation): void  $apply
     */
    private function transition(Reservation $reservation, ReservationAction $action, callable $apply): Reservation
    {
        return DB::transaction(function () use ($reservation, $action, $apply) {
            $locked = $this->guard->lockFor($reservation, $action);
            $apply($locked);

            return $locked;
        }, ReservationGuard::ATTEMPTS);
    }
}
