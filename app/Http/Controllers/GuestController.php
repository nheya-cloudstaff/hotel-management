<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateGuestRequest;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Reservation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GuestController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';

        return Inertia::render('guests', [
            'search' => $search,
            'guests' => Guest::with('lastStay.room')
                ->when($search !== '', fn ($query) => $query->nameContains($search))
                ->orderBy('name')
                ->get()
                ->map(fn (Guest $guest) => [
                    'id' => $guest->id,
                    'name' => $guest->name,
                    'last_stay' => $guest->lastStay ? [
                        'id' => $guest->lastStay->id,
                        'room' => $guest->lastStay->room->number,
                        'check_in' => $guest->lastStay->check_in->toDateString(),
                        'check_out' => $guest->lastStay->check_out->toDateString(),
                        'source' => $guest->lastStay->source->value,
                    ] : null,
                ]),
        ]);
    }

    public function show(Guest $guest): Response
    {
        $guest->load(['reservations' => fn ($query) => $query->with('room')->orderByDesc('check_in')->orderByDesc('id')]);

        return Inertia::render('guest', [
            'guest' => [
                'id' => $guest->id,
                'name' => $guest->name,
                'email' => $guest->email,
                'phone' => $guest->phone,
                'reservations' => $guest->reservations->map(fn (Reservation $reservation) => [
                    'id' => $reservation->id,
                    'room' => $reservation->room->number,
                    'check_in' => $reservation->check_in->toDateString(),
                    'check_out' => $reservation->check_out->toDateString(),
                    'source' => $reservation->source->value,
                    'status' => $reservation->status->value,
                ]),
            ],
        ]);
    }

    public function update(UpdateGuestRequest $request, Guest $guest): RedirectResponse
    {
        $previousName = $guest->name;

        try {
            $guest->update($request->validated());
        } catch (UniqueConstraintViolationException) {
            // Another request took the name between validation and the update.
            throw ValidationException::withMessages(['name' => 'Another guest already has this name.']);
        }

        if (! $guest->wasChanged()) {
            return back();
        }

        ActivityLog::record($request->user(), $previousName === $guest->name
            ? "{$request->user()->name} updated the contact details for {$guest->name}."
            : "{$request->user()->name} updated the contact details for {$guest->name} (formerly {$previousName}).");

        return back();
    }
}
