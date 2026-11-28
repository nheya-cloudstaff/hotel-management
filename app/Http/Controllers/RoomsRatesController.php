<?php

namespace App\Http\Controllers;

use App\Actions\Rooms\UpdateRoomTypeRate;
use App\Http\Requests\UpdateRoomTypeRateRequest;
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

    public function updateRate(UpdateRoomTypeRateRequest $request, UpdateRoomTypeRate $updateRate, RoomType $roomType): RedirectResponse
    {
        $updateRate->handle($request->user(), $roomType, $request->centavos());

        return back();
    }
}
