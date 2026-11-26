<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Http\Requests\StoreReservationRequest;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\RoomCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReservationController extends Controller
{
    public function index(Request $request, RoomCalendar $calendar): Response
    {
        return Inertia::render('reservations', [
            'calendar' => $calendar->week($request->query('start')),
            'reservations' => Reservation::with(['guest', 'room'])->orderBy('check_in')->orderBy('id')->get()
                ->map(fn (Reservation $reservation) => [
                    'id' => $reservation->id,
                    'guest' => $reservation->guest->name,
                    'source' => $reservation->source->value,
                    'room' => $reservation->room->number,
                    'check_in' => $reservation->check_in->toDateString(),
                    'check_out' => $reservation->check_out->toDateString(),
                    'status' => $reservation->status->value,
                ]),
            'rooms' => Room::with('roomType')->orderBy('number')->get()->map(fn (Room $room) => [
                'id' => $room->id,
                'number' => $room->number,
                'room_type' => $room->roomType->name,
            ]),
        ]);
    }

    public function store(StoreReservationRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $reservation = DB::transaction(function () use ($data) {
            $guest = Guest::firstOrCreate(['name' => $data['guest_name']]);

            return $guest->reservations()->create([
                'room_id' => $data['room_id'],
                'check_in' => $data['check_in'],
                'check_out' => $data['check_out'],
                'source' => $data['source'],
                'status' => ReservationStatus::Confirmed,
            ]);
        });

        ActivityLog::record($request->user(), sprintf(
            '%s created a reservation for %s in room %s (%s – %s).',
            $request->user()->name,
            $reservation->guest->name,
            $reservation->room->number,
            $reservation->check_in->format('M j'),
            $reservation->check_out->format('M j'),
        ));

        return back();
    }
}
