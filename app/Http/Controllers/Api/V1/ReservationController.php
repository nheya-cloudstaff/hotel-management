<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Reservations\CreateReservation;
use App\Actions\Reservations\UpdateReservation;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Requests\UpdateReservationRequest;
use App\Http\Resources\ReservationDetailResource;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Services\RoomCalendar;
use App\Support\QueryDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationController extends Controller
{
    /**
     * List reservations by check-in date.
     *
     * Optional filters: `status`, `from`/`to` (Y-m-d; stays with a night in that range) and `search` (guest name).
     * Invalid filter values are ignored.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = ReservationStatus::tryFrom($this->text($request, 'status') ?? '');
        $from = QueryDate::parse($request->query('from'))?->toDateString();
        $to = QueryDate::parse($request->query('to'))?->toDateString();
        $search = $this->text($request, 'search');

        $reservations = Reservation::with(['guest', 'room.roomType'])
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($from, fn (Builder $query) => $query->where('check_out', '>', $from))
            ->when($to, fn (Builder $query) => $query->where('check_in', '<=', $to))
            ->when($search, fn (Builder $query) => $query->whereHas('guest', fn (Builder $guest) => $guest->nameContains($search)))
            ->orderBy('check_in')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return ReservationResource::collection($reservations);
    }

    /**
     * The weekly room calendar, starting at `start` (Y-m-d) or two days before the business date.
     */
    public function calendar(Request $request, RoomCalendar $calendar): JsonResource
    {
        return JsonResource::make($calendar->week($request->query('start')));
    }

    public function show(Reservation $reservation): ReservationDetailResource
    {
        return new ReservationDetailResource($reservation->load(['guest', 'room.roomType']));
    }

    public function store(StoreReservationRequest $request, CreateReservation $createReservation): JsonResponse
    {
        $reservation = $createReservation->handle($request->user(), $request->validated());

        return (new ReservationDetailResource($reservation->loadMissing(['guest', 'room.roomType'])))->response()->setStatusCode(201);
    }

    public function update(UpdateReservationRequest $request, UpdateReservation $updateReservation, Reservation $reservation): ReservationDetailResource
    {
        $reservation = $updateReservation->handle($request->user(), $reservation, $request->validated());

        return new ReservationDetailResource($reservation->loadMissing(['guest', 'room.roomType']));
    }

    private function text(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
