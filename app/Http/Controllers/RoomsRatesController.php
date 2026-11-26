<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRoomTypeRateRequest;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class RoomsRatesController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('rooms-rates', [
            'rooms' => Room::with('roomType')->orderBy('number')->get()->map(fn (Room $room) => [
                'id' => $room->id,
                'number' => $room->number,
                'room_type' => $room->roomType->name,
                'base_rate' => $room->roomType->base_rate,
                'readiness' => $room->readiness->value,
                'inventory_status' => $room->inventory_status->value,
            ]),
            'roomTypes' => RoomType::orderBy('name')->get(['id', 'name', 'base_rate']),
        ]);
    }

    public function updateRate(UpdateRoomTypeRateRequest $request, RoomType $roomType): RedirectResponse
    {
        $previous = $roomType->base_rate;
        $roomType->update(['base_rate' => $request->centavos()]);

        ActivityLog::record(
            $request->user(),
            sprintf(
                '%s changed the %s rate from %s to %s.',
                $request->user()->name,
                $roomType->name,
                '₱'.number_format($previous / 100, 2),
                '₱'.number_format($roomType->base_rate / 100, 2),
            ),
        );

        return back();
    }
}
