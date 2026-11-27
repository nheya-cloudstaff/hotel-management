<?php

namespace App\Http\Controllers;

use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Requests\UpdateReservationRequest;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\ReservationGuard;
use App\Services\RoomCalendar;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function update(UpdateReservationRequest $request, ReservationGuard $guard, Reservation $reservation): RedirectResponse
    {
        $data = $request->validated();

        $reservation = DB::transaction(function () use ($guard, $reservation, $data) {
            $locked = $guard->lockFor($reservation, ReservationAction::Edit);
            $guard->lockRoom($data['room_id'], $data['check_in'], $data['check_out'], $locked->id);
            $locked->update($data);
            $locked->postRoomCharge();

            return $locked->load('room');
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($request->user(), sprintf(
            '%s changed the reservation for %s to room %s (%s – %s).',
            $request->user()->name,
            $reservation->guest->name,
            $reservation->room->number,
            $reservation->check_in->format('M j'),
            $reservation->check_out->format('M j'),
        ));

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
        $reservation->load(['guest', 'room.roomType']);
        $businessDate = Property::current()->business_date;

        return [
            'id' => $reservation->id,
            'guest' => $reservation->guest->name,
            'room_id' => $reservation->room_id,
            'room' => $reservation->room->number,
            'room_type' => $reservation->room->roomType->name,
            'check_in' => $reservation->check_in->toDateString(),
            'check_out' => $reservation->check_out->toDateString(),
            'nights' => $reservation->nights(),
            'source' => $reservation->source->value,
            'status' => $reservation->status->value,
            'balance' => $reservation->balance(),
            'actions' => array_map(fn (ReservationAction $action) => $action->value, $reservation->allowedActions($businessDate)),
            'check_in_blocked' => $this->blockedReason($reservation, ReservationAction::CheckIn, $businessDate),
            'check_out_blocked' => $this->blockedReason($reservation, ReservationAction::CheckOut, $businessDate),
        ];
    }

    /**
     * The reason a status-appropriate action is blocked (e.g. a dirty room or an unpaid balance), for display.
     */
    private function blockedReason(Reservation $reservation, ReservationAction $action, CarbonInterface $businessDate): ?string
    {
        return $reservation->status === $action->requiredStatus() ? $reservation->blocker($action, $businessDate) : null;
    }

    public function store(StoreReservationRequest $request, ReservationGuard $guard): RedirectResponse
    {
        $data = $request->validated();

        $reservation = DB::transaction(function () use ($guard, $data) {
            $guard->lockRoom($data['room_id'], $data['check_in'], $data['check_out']);
            $guest = Guest::firstOrCreate(['name' => $data['guest_name']]);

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
