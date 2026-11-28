<?php

namespace App\Http\Controllers;

use App\Actions\Reservations\CreateReservation;
use App\Actions\Reservations\UpdateReservation;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Requests\UpdateReservationRequest;
use App\Http\Resources\ReservationDetailResource;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\RoomCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class ReservationController extends Controller
{
    public function index(Request $request, RoomCalendar $calendar): Response
    {
        return $this->page($request, $calendar);
    }

    public function show(Request $request, RoomCalendar $calendar, Reservation $reservation): Response
    {
        return $this->page($request, $calendar, $reservation);
    }

    public function update(UpdateReservationRequest $request, UpdateReservation $updateReservation, Reservation $reservation): RedirectResponse
    {
        $updateReservation->handle($request->user(), $reservation, $request->validated());

        return back();
    }

    private function page(Request $request, RoomCalendar $calendar, ?Reservation $selected = null): Response
    {
        return Inertia::render('reservations', [
            'selected' => $selected ? $this->detail($selected) : null,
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

    /**
     * @return array<string, mixed>
     */
    private function detail(Reservation $reservation): array
    {
        $detail = (new ReservationDetailResource($reservation->load(['guest', 'room.roomType'])))->resolve();

        // The page shows the balance as plain centavos and doesn't need the guest id.
        return [...Arr::except($detail, ['guest_id']), 'balance' => $detail['balance']['amount']];
    }

    public function store(StoreReservationRequest $request, CreateReservation $createReservation): RedirectResponse
    {
        $createReservation->handle($request->user(), $request->validated());

        return back();
    }
}
